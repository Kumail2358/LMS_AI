<?php

namespace App\Services;

use App\Models\GradeLevel;
use App\Models\Student;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Throwable;

/** Adds students and their parents from an Excel or CSV file: every row, or none if any row is wrong. */
class StudentImport
{
    public const COLUMNS = [
        'name'              => 'Student name',
        'grade'             => 'Grade',
        'admission_no'      => 'Admission no',
        'gender'            => 'Gender',
        'date_of_birth'     => 'Date of birth',
        'b_form_number'     => 'B-Form no',
        'phone'             => 'Phone',
        'email'             => 'Email',
        'address'           => 'Address',
        'guardian_name'     => 'Parent name',
        'guardian_relation' => 'Relation',
        'guardian_phone'    => 'Parent phone',
        'guardian_email'    => 'Parent email',
    ];

    public const MAX_ROWS = 1000;

    public function __construct(private FamilyService $families)
    {
    }

    /** An empty file with the right headings. */
    public static function template(): Spreadsheet
    {
        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Students');
        $sheet->fromArray(array_values(self::COLUMNS));
        $sheet->getStyle('A1:M1')->getFont()->setBold(true);
        foreach (range('A', 'M') as $column) {
            $sheet->getColumnDimension($column)->setWidth(18);
            // As text, so Excel keeps leading zeros and does not reorder dates.
            $sheet->getStyle("{$column}2:{$column}" . (self::MAX_ROWS + 1))->getNumberFormat()->setFormatCode('@');
        }

        return $book;
    }

    /** @return array{created: int, errors: string[]} */
    public function run(string $path, string $extension, int $institutionId, ?int $campusId): array
    {
        try {
            $rows = $this->read($path, $extension);
        } catch (Throwable $e) {
            report($e);

            return ['created' => 0, 'errors' => ['The file could not be read. Save it as .xlsx or .csv and try again.']];
        }

        $errors = $this->check($rows, $institutionId);

        if ($errors) {
            return ['created' => 0, 'errors' => $errors];
        }

        $grades = $this->grades($institutionId);

        DB::transaction(function () use ($rows, $grades, $institutionId, $campusId) {
            foreach ($rows as $row) {
                $student = $this->families->createStudent($institutionId, $campusId, [
                    'name' => $row['name'], 'email' => $row['email'], 'phone' => $row['phone'], 'gender' => $row['gender'],
                    'date_of_birth' => $row['date_of_birth'], 'address' => $row['address'],
                ], array_filter(['student_id' => $row['admission_no']]) + [
                    'grade_level_id' => $grades[mb_strtolower($row['grade'])],
                    'b_form_number'  => $row['b_form_number'],
                ]);

                if ($row['guardian_name']) {
                    $this->families->linkGuardian($student, [
                        'name'  => $row['guardian_name'], 'relation' => $row['guardian_relation'],
                        'phone' => $row['guardian_phone'], 'email' => $row['guardian_email'],
                    ]);
                }
            }
        });

        return ['created' => $rows->count(), 'errors' => []];
    }

    // ── Reading ────────────────────────────────────────────────────────────────

    /** Rows keyed by their number in the file, so errors point at the right line. */
    private function read(string $path, string $extension): Collection
    {
        $reader = IOFactory::createReader($extension === 'csv' ? 'Csv' : 'Xlsx')->setReadDataOnly(true);
        $sheet  = $reader->load($path)->getSheet(0);
        $rows   = $sheet->rangeToArray('A1:' . $sheet->getHighestDataColumn() . min($sheet->getHighestDataRow(), self::MAX_ROWS + 2), null, false, false);

        $wanted  = array_flip(array_map(fn ($heading) => $this->heading($heading), self::COLUMNS));
        $columns = array_map(fn ($heading) => $wanted[$this->heading($heading)] ?? null, array_shift($rows) ?? []);

        return collect($rows)
            ->mapWithKeys(fn (array $cells, int $index) => [$index + 2 => $this->clean($cells, $columns)])
            ->filter(fn (array $row) => array_filter($row, fn ($value) => $value !== null));
    }

    private function heading(mixed $text): string
    {
        return preg_replace('/[^a-z]/', '', mb_strtolower((string) $text));
    }

    private function clean(array $cells, array $columns): array
    {
        $row = array_fill_keys(array_keys(self::COLUMNS), null);

        foreach ($columns as $index => $field) {
            $value = trim((string) ($cells[$index] ?? ''));
            if ($field && $value !== '') {
                $row[$field] = $value;
            }
        }

        $row['date_of_birth']  = $this->date($row['date_of_birth']);
        $row['phone']          = Phone::normalise($row['phone']);
        $row['guardian_phone'] = Phone::normalise($row['guardian_phone']);

        foreach (['gender', 'guardian_relation', 'email', 'guardian_email'] as $field) {
            $row[$field] = $row[$field] === null ? null : mb_strtolower($row[$field]);
        }
        $row['gender'] = ['m' => 'male', 'boy' => 'male', 'f' => 'female', 'girl' => 'female'][$row['gender']] ?? $row['gender'];

        return $row;
    }

    /** Excel's own dates, 2015-03-31, or day first as in 31/03/2015. Anything else is returned as it is, and refused later. */
    private function date(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (preg_match('/^\d{5}(\.\d+)?$/', $value)) {
            return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }
        if (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $value, $match)) {
            [, $year, $month, $day] = $match;
        } elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $value, $match)) {
            [, $day, $month, $year] = $match;
        }

        // checkdate, because Carbon would quietly turn 31 February into 3 March.
        if (isset($day) && checkdate((int) $month, (int) $day, (int) $year)) {
            return sprintf('%04d-%02d-%02d', $year, $month, $day);
        }

        return $value;
    }

    // ── Checking ───────────────────────────────────────────────────────────────

    /** @return string[] */
    private function check(Collection $rows, int $institutionId): array
    {
        if ($rows->isEmpty()) {
            return ['The file has no students. Keep the headings from the template and add one student per row.'];
        }
        if ($rows->count() > self::MAX_ROWS) {
            return ['The file has more than ' . number_format(self::MAX_ROWS) . ' students. Split it into smaller files.'];
        }

        $grades   = $this->grades($institutionId);
        $existing = $this->existingStudents($institutionId);
        $takenIds = Student::whereIn('student_id', $rows->pluck('admission_no')->filter())->pluck('student_id')->map(fn ($id) => mb_strtolower($id))->flip();
        $taken    = User::whereIn('email', $rows->pluck('email')->filter())->pluck('email')->map(fn ($email) => mb_strtolower($email))->flip();
        $seen     = [];
        $errors   = [];

        foreach ($rows as $number => $row) {
            $problems = Validator::make($row, [
                'name'              => 'required|string|max:255',
                'grade'             => 'required',
                'admission_no'      => 'nullable|string|max:50',
                'gender'            => 'nullable|in:male,female,other',
                'date_of_birth'     => 'nullable|date_format:Y-m-d|before:today',
                'b_form_number'     => 'nullable|string|max:20',
                'phone'             => 'nullable|string|max:20',
                'email'             => 'nullable|email|max:255',
                'address'           => 'nullable|string|max:255',
                'guardian_name'     => 'nullable|required_with:guardian_phone,guardian_email|string|max:255',
                'guardian_relation' => 'nullable|string|max:50',
                'guardian_phone'    => 'nullable|string|max:20',
                'guardian_email'    => 'nullable|email|max:255|different:email',
            ], [
                'date_of_birth.date_format' => 'The Date of birth must look like 31/03/2015.',
            ], self::COLUMNS)->errors()->all();

            if ($row['grade'] !== null && !isset($grades[mb_strtolower($row['grade'])])) {
                $problems[] = "There is no grade called {$row['grade']}. Add it under Grade Levels first.";
            }
            if ($row['admission_no'] !== null && isset($takenIds[mb_strtolower($row['admission_no'])])) {
                $problems[] = "Admission no {$row['admission_no']} is already in use.";
            }
            if ($row['email'] !== null && isset($taken[$row['email']])) {
                $problems[] = "{$row['email']} is already in use.";
            }
            if ($this->families->emailClashes($institutionId, $row['guardian_email'])) {
                $problems[] = "{$row['guardian_email']} belongs to an account that is not a parent at this school.";
            }

            // The same child twice in the file, or already in the school from an earlier upload.
            $child = $this->childKeys($row['name'], $row['date_of_birth'], $row['guardian_phone']);
            if ($existing->hasAny($child)) {
                $problems[] = "{$row['name']} is already in the school.";
            }
            foreach (['child' => $child, 'admission no' => [mb_strtolower((string) $row['admission_no'])], 'email' => [$row['email']]] as $kind => $values) {
                $values = array_filter($values);
                if ($first = array_values(array_intersect_key($seen[$kind] ?? [], array_flip($values)))[0] ?? null) {
                    $problems[] = "Row {$first} has the same {$kind}.";
                }
                $seen[$kind] = ($seen[$kind] ?? []) + array_fill_keys($values, $number);
            }

            foreach ($problems as $problem) {
                $errors[] = "Row {$number}: {$problem}";
            }
        }

        // A parent's email cannot also be a student's further down the file.
        foreach ($rows->pluck('guardian_email')->filter()->unique()->intersect($rows->pluck('email')->filter()) as $email) {
            $errors[] = "{$email} is used for both a parent and a student.";
        }

        return $errors;
    }

    private function grades(int $institutionId): Collection
    {
        return GradeLevel::where('institution_id', $institutionId)->pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id]);
    }

    private function existingStudents(int $institutionId): Collection
    {
        return Student::where('institution_id', $institutionId)->with(['user', 'guardians.user'])->get()
            ->flatMap(fn (Student $student) => $student->guardians->pluck('user.phone')->push(null)
                ->flatMap(fn ($phone) => $this->childKeys($student->user->name, $student->user->date_of_birth?->format('Y-m-d'), $phone)))
            ->flip();
    }

    /**
     * A name alone is not enough to call two children the same: it takes the birthday or the parent's phone too.
     *
     * @return string[]
     */
    private function childKeys(?string $name, ?string $birthday, ?string $phone): array
    {
        return array_map(fn ($value) => mb_strtolower((string) $name) . '|' . $value, array_filter([$birthday, $phone]));
    }
}
