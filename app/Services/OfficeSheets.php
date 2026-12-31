<?php

namespace App\Services;

use App\Support\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Reads the workbooks a school office keeps its fees in, and changes nothing. "The School Sheet" has a sheet for each
 * class and every receipt (RectData). The Collection workbook has the GR register. An older register can fill gaps.
 */
class OfficeSheets
{
    /** The fees of the register, by the letter of their column. */
    public const FEES = ['L' => 'tuition', 'M' => 'annual', 'N' => 'computer'];

    private const NUMERALS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /** @var string[] what stops the import */
    private array $errors = [];

    /** @var string[] what the office should know, and the import can go on without */
    private array $notes = [];

    /**
     * @return array{year: int, months: int, fees: array<string, array<string, int|float>>, students: array<int, array>, errors: string[], notes: string[]}
     *         "months" is how many months are billed, from April. Students and their months are keyed by GR number and "2026-04".
     */
    public function read(string $schoolSheet, string $collection, ?string $details = null): array
    {
        $this->errors = $this->notes = [];

        $school  = $this->open($schoolSheet, 'school_sheet', fn (string $name) => $name === 'RectData' || $this->className($name));
        $classes = collect($school)->except('RectData')->filter(fn (Worksheet $sheet) => str_contains($this->text($sheet, 'B1'), 'Fee Collection'));
        if (!isset($school['RectData']) || $classes->isEmpty()) {
            $this->refuse('school_sheet', 'This is not The School Sheet: it needs the class sheets (M1 to X) and the sheet RectData.');
        }
        $office = $this->open($collection, 'collection', fn (string $name) => $name === '1617' || preg_match('/^GR20\d{4}$/', $name));
        $gr     = collect($office)->keys()->filter(fn (string $name) => str_starts_with($name, 'GR'))->sort()->last();
        if (!$gr) {
            $this->refuse('collection', 'This is not the Collection workbook: it needs the register sheet, such as GR202627.');
        }

        $year = (int) $this->value($classes->first(), 'Q1');
        if ($year < 2000 || $year > 2100) {
            $this->refuse('school_sheet', "The sheet {$classes->keys()->first()} has no year in cell Q1.");
        }
        $months = $classes->map(fn (Worksheet $sheet) => (int) $this->value($sheet, 'T1'))->unique();
        if ($months->count() > 1 || $months->first() < 1 || $months->first() > 12) {
            $this->refuse('school_sheet', 'Cell T1, the number of months to pay so far, must be the same on every class sheet.');
        }

        $register = $this->register($office[$gr]);
        $students = $this->students($classes, $register);
        $this->receipts($school['RectData'], $year, $students, $register);
        if (isset($office['1617'])) {
            $this->compare($office['1617'], $students);
        }
        if ($details) {
            $this->fillGaps($details, $students);
        }
        $fees = $this->fees($students, $register);
        $this->checkPayments($students, $year, $months->first());
        $this->contacts($students);

        return ['year' => $year, 'months' => $months->first(), 'fees' => $fees, 'students' => $students, 'errors' => $this->errors, 'notes' => $this->notes];
    }

    /** "IIB" is class II, section B. "VIII" has no section. */
    private function className(string $name): ?array
    {
        $name = strtoupper(trim($name));

        return preg_match('/^(M\d|' . implode('|', array_reverse(self::NUMERALS)) . ')([A-H]?)$/', $name, $match)
            ? ['grade' => $match[1], 'section' => $match[2] ?: null] : null;
    }

    /** Where a class stands in the school: M1, M2, M3, then I to XII. */
    public static function rank(string $grade): int
    {
        return $grade[0] === 'M' ? (int) substr($grade, 1) : 10 + array_search($grade, self::NUMERALS, true);
    }

    /** The same class under another name: "Class 7", "Grade VII" and "vii" are all VII. */
    public static function gradeKey(string $name): string
    {
        $name = strtoupper(trim(preg_replace('/\b(class|grade)\b/i', '', $name)));

        return ctype_digit($name) ? self::NUMERALS[(int) $name - 1] ?? $name : $name;
    }

    // ── Sheets ─────────────────────────────────────────────────────────────────

    /** @return array<string, Worksheet> */
    private function open(string $path, string $field, callable $wanted): array
    {
        try {
            // The columns after AD hold the office's own sums. Leaving them out keeps the memory low.
            $reader = IOFactory::createReader('Xlsx')->setReadDataOnly(true)->setReadFilter(new class implements IReadFilter {
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return strlen($columnAddress) === 1 || $columnAddress <= 'AD';
                }
            });
            $names  = array_values(array_filter($reader->listWorksheetNames($path), $wanted));
            $book   = $names ? $reader->setLoadSheetsOnly($names)->load($path) : null;
        } catch (Throwable $problem) {
            report($problem);
            $this->refuse($field, 'The file could not be read. Open it in Excel, save it as .xlsx and try again.');
        }

        return collect($names)->mapWithKeys(fn (string $name) => [$name => $book->getSheetByName($name)])->all();
    }

    /** What the cell shows. A formula keeps the answer Excel saved with it. */
    private function value(Worksheet $sheet, string $cell): mixed
    {
        if (!$sheet->cellExists($cell)) {
            return null;
        }
        $cell  = $sheet->getCell($cell);
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();

        return is_string($value) ? trim(preg_replace('/\s+/u', ' ', $value)) : $value;
    }

    private function text(Worksheet $sheet, string $cell): string
    {
        $value = (string) $this->value($sheet, $cell);

        // The office's formulas give 0 for an empty cell.
        return $value === '0' || str_starts_with($value, '#') ? '' : $value;
    }

    private function number(Worksheet $sheet, string $cell): int
    {
        $value = $this->value($sheet, $cell);

        return is_numeric($value) && (float) $value === floor((float) $value) ? (int) $value : 0;
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    // ── Students ───────────────────────────────────────────────────────────────

    /** The first line of each GR number. Lines further down are old class lists. */
    private function register(Worksheet $sheet): array
    {
        $register = [];

        foreach (range(1, $sheet->getHighestDataRow()) as $row) {
            $gr = $this->number($sheet, "C{$row}");
            if (!$gr || isset($register[$gr]) || $this->text($sheet, "E{$row}") === '') {
                continue;
            }
            // Messages go to the first number, so a mobile comes before a landline.
            $phones = collect(['J', 'K'])->map(fn (string $column) => Phone::normalise($this->text($sheet, "{$column}{$row}")))
                ->filter()->unique()->sortBy(fn (string $phone) => Phone::international($phone) === null)->values();
            $register[$gr] = [
                'name' => $this->text($sheet, "E{$row}"), 'father' => $this->text($sheet, "F{$row}"), 'class' => $this->text($sheet, "D{$row}"),
                'born' => $this->date($sheet, "G{$row}", "GR {$gr}, date of birth"), 'admitted' => $this->date($sheet, "H{$row}", "GR {$gr}, date of admission"),
                'address' => $this->text($sheet, "I{$row}"),
                'phone' => $phones[0] ?? null, 'phone_2' => $phones[1] ?? null,
                'gender' => $this->value($sheet, "T{$row}") ? 'male' : ($this->value($sheet, "U{$row}") ? 'female' : null),
                'cnic' => $this->text($sheet, "AC{$row}"), 'b_form' => $this->text($sheet, "AD{$row}"),
                'fees' => array_map(fn (string $column) => (float) $this->value($sheet, "{$column}{$row}"), array_flip(self::FEES)),
            ];
        }

        return $register;
    }

    /** @param Collection<string, Worksheet> $classes */
    private function students(Collection $classes, array $register): array
    {
        $students = [];

        foreach ($classes as $name => $sheet) {
            foreach (range(5, $sheet->getHighestDataRow()) as $row) {
                $gr = $this->number($sheet, "B{$row}");
                // Each student has two lines: numbered with the amounts, then the receipts.
                if (!$gr || !$this->number($sheet, "A{$row}")) {
                    continue;
                }
                if (isset($students[$gr])) {
                    $this->errors[] = "GR {$gr} is on the sheets {$students[$gr]['sheet']} and {$name}.";
                    continue;
                }
                if (!isset($register[$gr])) {
                    $this->errors[] = "GR {$gr} is on the sheet {$name} and not in the register.";
                    continue;
                }
                $register[$gr]['gender'] ??= $this->value($sheet, "D{$row}") ? 'male' : ($this->value($sheet, "E{$row}") ? 'female' : null);
                $students[$gr] = $register[$gr] + $this->className($name) + ['sheet' => $name, 'active' => true, 'months' => [],
                    'fee' => (float) $this->value($sheet, "U{$row}"), 'owes' => (float) $this->value($sheet, "V{$row}")];
            }
        }

        if (!$students) {
            $this->refuse('school_sheet', 'The class sheets have no students.');
        }

        return $students;
    }

    /** Fills what the register leaves empty from an older register, by GR number. Nothing that is there is changed. */
    private function fillGaps(string $path, array &$students): void
    {
        $filled = 0;
        $labels = ['FATHER CNIC #' => 'cnic', 'STUDENT B FORM #' => 'b_form', 'PHONE #' => 'phone', 'ADDRESS' => 'address'];

        foreach ($this->open($path, 'details', fn () => true) as $sheet) {
            $columns = [];
            foreach (range(1, Coordinate::columnIndexFromString($sheet->getHighestDataColumn())) as $index) {
                $letter = Coordinate::stringFromColumnIndex($index);
                if ($field = $labels[strtoupper($this->text($sheet, "{$letter}1"))] ?? null) {
                    $columns[$field] = $letter;
                }
            }
            if (!$columns) {
                continue;
            }
            foreach (range(2, max(2, $sheet->getHighestDataRow())) as $row) {
                $gr = $this->number($sheet, "C{$row}");
                // The name must agree too, in case a number was used again.
                if (!isset($students[$gr]) || !$this->sameName($students[$gr]['name'], $this->text($sheet, "D{$row}"))) {
                    continue;
                }
                foreach ($columns as $field => $letter) {
                    $value = $this->text($sheet, "{$letter}{$row}");
                    $value = $field === 'phone' ? Phone::normalise($value) : $value;
                    if ($value && !$students[$gr][$field]) {
                        $students[$gr][$field] = $value;
                        $filled++;
                    }
                }
            }
        }

        if (!$filled) {
            $this->notes[] = 'The student details file added nothing. It is read by the GR numbers in column C and the headings in the first row.';
        } else {
            $this->notes[] = "The student details file filled in {$filled} missing details.";
        }
    }

    // ── Receipts ───────────────────────────────────────────────────────────────

    private function receipts(Worksheet $sheet, int $year, array &$students, array $register): void
    {
        $lines = [];
        foreach (range(2, max(2, $sheet->getHighestDataRow())) as $row) {
            $gr = $this->number($sheet, "C{$row}");
            if (!$gr) {
                continue;
            }
            $month   = $this->value($sheet, "G{$row}");
            $line    = ['row' => $row, 'gr' => $gr, 'receipt' => $this->number($sheet, "D{$row}"), 'date' => $this->text($sheet, "B{$row}"),
                'amount' => (float) $this->value($sheet, "Q{$row}"), 'month' => is_numeric($month) ? Carbon::instance(Date::excelToDateTimeObject((float) $month))->format('Y-m') : null];
            $problem = match (true) {
                !$line['receipt']                               => 'no receipt number',
                $line['amount'] <= 0                            => 'no amount',
                !$line['month']                                 => 'no month',
                !$this->inYear($line['month'], $year)           => "a month outside April {$year} to March " . ($year + 1),
                !isset($register[$gr])                          => "GR {$gr}, who is not in the register",
                default                                         => null,
            };
            $problem ? $this->errors[] = "RectData, row {$row} has {$problem}." : $lines[] = $line;
        }

        // Dates have no year. Receipts for this April were also written in the winter before it, and those numbers are lower than April's own.
        $april = collect($lines)->filter(fn (array $line) => preg_match('#^\d{1,2}/0?4$#', $line['date']))->median('receipt') ?? 0;

        foreach ($lines as $line) {
            $day = $this->receiptDay($line, $year, $april);
            if (!$day) {
                $this->errors[] = "RectData, row {$line['row']} has the date \"{$line['date']}\", which cannot be read or is still to come.";
                continue;
            }
            ['gr' => $gr, 'month' => $month] = $line;
            // Paid this year and on no class sheet any more: they left. Their money still counts.
            $students[$gr] ??= $register[$gr] + ($this->className($register[$gr]['class']) ?? ['grade' => null, 'section' => null])
                + ['sheet' => null, 'active' => false, 'months' => [], 'fee' => $line['amount'], 'owes' => 0.0];

            if (isset($students[$gr]['months'][$month])) {
                $this->errors[] = "GR {$gr} has two receipts for {$month}: {$students[$gr]['months'][$month]['receipt']} and {$line['receipt']}.";
                continue;
            }
            $students[$gr]['months'][$month] = ['receipt' => $line['receipt'], 'day' => $day, 'text' => $line['date'], 'amount' => $line['amount']];
        }

        $left = collect($students)->where('active', false);
        if ($left->isNotEmpty()) {
            $this->notes[] = 'With receipts and on no class sheet: GR ' . $left->keys()->sort()->join(', ') . '. They are added as withdrawn, so the money received adds up.';
        }

        $shared = collect($students)->flatMap(fn (array $student, int $gr) => collect($student['months'])->map(fn (array $paid) => ['gr' => $gr] + $paid)->values())->groupBy('receipt')->sortKeys();
        foreach ($shared as $receipt => $months) {
            if (($people = $months->pluck('gr')->unique())->count() > 1) {
                $this->notes[] = "Receipt {$receipt} is used for GR {$people->sort()->join(' and GR ')}. Both keep it.";
            }
        }
        foreach ($shared as $receipt => $months) {
            if ($months->groupBy('gr')->contains(fn (Collection $own) => $own->pluck('day')->unique()->count() > 1)) {
                $this->notes[] = "Receipt {$receipt} has more than one date for the same student.";
            }
        }
    }

    private function receiptDay(array $line, int $year, float $april): ?string
    {
        if (!preg_match('#^(\d{1,2})/(\d{1,2})$#', $line['date'], $match)) {
            return null;
        }
        [, $day, $month] = array_map('intval', $match);
        $early = $line['receipt'] < $april;
        $year  = match (true) {
            $month <= 3  => $early ? $year : $year + 1,
            $month >= 10 => $early ? $year - 1 : $year,
            default      => $year,
        };

        return checkdate($month, $day, $year) && Carbon::create($year, $month, $day)->lte(today()) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    private function inYear(string $month, int $year): bool
    {
        return $month >= "{$year}-04" && $month <= ($year + 1) . '-03';
    }

    /** The same receipts were typed twice, here and in RectData. Where they differ, RectData is used, because the class sheets follow it. */
    private function compare(Worksheet $sheet, array $students): void
    {
        $typed = [];
        foreach (range(2, max(2, $sheet->getHighestDataRow())) as $row) {
            $month = $this->value($sheet, "F{$row}");
            if (($gr = $this->number($sheet, "B{$row}")) && ($receipt = $this->number($sheet, "C{$row}")) && is_numeric($month)) {
                $typed[$receipt]["GR {$gr}, " . Date::excelToDateTimeObject((float) $month)->format('M Y')] = true;
            }
        }
        if (!$typed) {
            return;
        }

        $used = [];
        foreach ($students as $gr => $student) {
            foreach ($student['months'] as $month => $paid) {
                $used[$paid['receipt']]["GR {$gr}, " . Carbon::parse("{$month}-01")->format('M Y')] = true;
            }
        }
        // The Collection sheet starts later in the year, so a receipt that only RectData has is not a difference.
        foreach ($typed as $receipt => $there) {
            $here = $used[$receipt] ?? [];
            if (array_diff_key($here, $there) || array_diff_key($there, $here)) {
                $this->notes[] = "Receipt {$receipt} differs. The School Sheet has " . (implode(' and ', array_keys($here)) ?: 'nothing')
                    . ', the Collection workbook has ' . implode(' and ', array_keys($there)) . '. The School Sheet is used.';
            }
        }
    }

    // ── Checks ─────────────────────────────────────────────────────────────────

    /**
     * What each class pays in full, and from that each student's discount.
     *
     * @return array<string, array<string, float>> by class, then by fee
     */
    private function fees(array &$students, array $register): array
    {
        $fees = [];
        foreach (collect($students)->where('active', true)->groupBy('grade', true) as $grade => $class) {
            // The full fee is the highest one that the register and the class sheet agree on.
            $agreed = $class->filter(fn (array $student) => $student['fee'] > 0 && array_sum($student['fees']) === $student['fee'])->sortByDesc('fee')->first();
            if (!$agreed) {
                $this->errors[] = "No fee in class {$grade} is the same on the class sheet and in the register.";
                continue;
            }
            $fees[$grade] = $agreed['fees'];
        }
        uksort($fees, fn (string $a, string $b) => self::rank($a) <=> self::rank($b));

        foreach ($students as $gr => &$student) {
            $student += ['tuition_off' => 0.0, 'all_off' => 0.0];
            $full     = $fees[$student['grade']] ?? null;
            if (!$full) {
                if (!$student['active']) {
                    $this->errors[] = "GR {$gr} has receipts, but the register has no class for them that is on the sheets.";
                }
                continue;
            }
            $off = round(array_sum($full) - $student['fee'], 2);
            // Percentages have two decimals, so the discount must come out right to the rupee.
            $percent = $full['tuition'] > 0 ? round($off / $full['tuition'] * 100, 2) : 0;

            if ($student['fee'] <= 0) {
                $student['all_off'] = 100.0;
                $this->notes[]      = "GR {$gr} has no fee on the sheet {$student['sheet']}" . (array_sum($student['fees']) > 0 ? ' and ' . number_format(array_sum($student['fees'])) . ' in the register' : '') . '. They are added as free.';
            } elseif ($off < 0 || $off > $full['tuition'] || abs($full['tuition'] * $percent / 100 - $off) >= 0.005) {
                $this->errors[] = "GR {$gr} pays " . number_format($student['fee']) . ', which is not the fee of class ' . $student['grade'] . ' (' . number_format(array_sum($full)) . ') less a part of the tuition.';
            } else {
                $student['tuition_off'] = $percent;
                if ($student['active'] && array_sum($student['fees']) !== $student['fee']) {
                    $this->notes[] = "GR {$gr} pays " . number_format($student['fee']) . " on the sheet {$student['sheet']} and " . number_format(array_sum($student['fees'])) . ' in the register. The class sheet is used.';
                }
            }
        }

        return $fees;
    }

    /** Every receipt is for a whole month, and what is left agrees with the class sheet. */
    private function checkPayments(array $students, int $year, int $months): void
    {
        $billed = self::billed($year, $months);

        foreach ($students as $gr => $student) {
            foreach ($student['months'] as $month => $paid) {
                if ($paid['amount'] !== $student['fee']) {
                    $this->errors[] = "GR {$gr} paid " . number_format($paid['amount']) . " for {$month}, and the fee is " . number_format($student['fee']) . '.';
                }
            }
            if (!$student['active']) {
                continue;
            }
            $unpaid = count(array_diff($billed, array_keys($student['months'])));
            $ahead  = count(array_diff(array_keys($student['months']), $billed));
            if (($unpaid - $ahead) * $student['fee'] !== $student['owes']) {
                $this->notes[] = "GR {$gr} owes " . number_format($student['owes']) . " on the sheet {$student['sheet']}, and " . number_format(($unpaid - $ahead) * $student['fee']) . ' by the receipts in RectData. The receipts are used.';
            }
            if ($ahead) {
                $this->notes[] = "GR {$gr} has paid " . number_format($ahead * $student['fee']) . ' for months that are not due yet. The class sheet takes this off what is owed. OmniEdu shows those months as paid.';
            }
        }
    }

    /** @return string[] the months billed so far, from April */
    public static function billed(int $year, int $months): array
    {
        return array_map(fn (int $offset) => Carbon::create($year, 4)->addMonths($offset)->format('Y-m'), range(0, $months - 1));
    }

    private function contacts(array &$students): void
    {
        $everyone = collect($students)->where('active', true);
        if (($without = $everyone->filter(fn (array $student) => !$student['phone']))->isNotEmpty()) {
            $this->notes[] = "Without a phone number, so their parents cannot be messaged ({$without->count()}): GR " . $without->keys()->sort()->join(', ') . '.';
        }
        foreach ($everyone as $gr => $student) {
            if ($student['phone'] && !Phone::international($student['phone'])) {
                $this->notes[] = "GR {$gr} has the phone number {$student['phone']}, which is not a mobile number, so messages cannot reach it.";
            }
        }

        // One parent for each family. A phone alone is not enough: the sheets have the same number for fathers who are not related.
        $families = [];
        foreach ($students as $gr => &$student) {
            $match = collect($families)->search(fn (array $parent) => $this->sameName($parent['name'], $student['father'])
                && (($parent['phone'] && $parent['phone'] === $student['phone']) || ($parent['cnic'] && $parent['cnic'] === $student['cnic'])));
            if ($match === false) {
                $match            = $gr;
                $families[$match] = ['name' => $student['father'], 'phone' => $student['phone'], 'cnic' => $student['cnic']];
            }
            $student['family'] = $match;
        }
        unset($student);

        foreach (collect($students)->filter(fn (array $student) => (bool) $student['phone'])->groupBy('phone', true) as $phone => $sharing) {
            if ($sharing->unique('family')->count() > 1) {
                $this->notes[] = "{$phone} is the phone of " . $sharing->unique('family')->map(fn (array $student, int $gr) => "{$student['father']} (GR {$gr})")->join(' and ') . '. They are kept as different parents.';
            }
        }
    }

    /** "SAMPLE WAHID" and "SAMPLE WAHEED" are one person, "SAMPLE WAHID" and "OTHER NAME" are not. */
    public static function sameName(string $one, string $two): bool
    {
        [$one, $two] = array_map(fn (string $name) => preg_replace('/[^A-Z]/', '',
            preg_replace('/\b(MUHAMMAD|MOHAMMAD|MUHAMMED|MOHAMMED|SYEDA?|SHAIKH)\b/', '', strtoupper($name))) ?: preg_replace('/[^A-Z]/', '', strtoupper($name)), [$one, $two]);
        if ($one === '' || $two === '') {
            return false;
        }
        similar_text($one, $two, $percent);

        return $percent >= 70 || (min(strlen($one), strlen($two)) >= 4 && (str_starts_with($one, $two) || str_starts_with($two, $one)));
    }

    /** Day first, as in 21-09-2021, or a real Excel date. */
    private function date(Worksheet $sheet, string $cell, string $what): ?string
    {
        $value = $this->text($sheet, $cell);
        if (is_numeric($value) && $value > 10000) {
            return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }
        if (preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$#', $value, $match) && checkdate((int) $match[2], (int) $match[1], (int) $match[3])) {
            return sprintf('%04d-%02d-%02d', $match[3], $match[2], $match[1]);
        }
        if ($value !== '') {
            $this->notes[] = "{$what} is \"{$value}\", which is not a date. It is left empty.";
        }

        return null;
    }
}
