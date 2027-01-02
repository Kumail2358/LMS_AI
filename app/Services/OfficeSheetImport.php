<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\BookReceipt;
use App\Models\Campus;
use App\Models\ClassFee;
use App\Models\ClassSection;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\ParentGuardian;
use App\Models\Payment;
use App\Models\Student;
use App\Support\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Puts what OfficeSheets read into the school: classes, fees, students, parents, the year's bills and the receipts. All of it or nothing. */
class OfficeSheetImport
{
    /** The fees of the workbooks as OmniEdu's fee types. A tuition type that the school already has is used under its own name. */
    private const FEE_TYPES = ['tuition' => 'Monthly Fee', 'annual' => 'Annual Charges', 'computer' => 'Computer Fee'];

    public function __construct(private FamilyService $families, private ChallanRun $challans)
    {
    }

    /**
     * What the import would do in this campus, without doing it.
     *
     * @return array{errors: string[], changes: string[], totals: array<string, int|float>}
     */
    public function check(array $plan, Campus $campus): array
    {
        $errors  = $plan['errors'];
        $changes = [];
        $school  = $campus->institution;

        // The number is unique over every school of the site.
        $taken = Student::whereIn('student_id', array_map('strval', array_keys($plan['students'])))->pluck('student_id');
        if ($taken->isNotEmpty()) {
            $errors[] = "{$taken->count()} of these GR numbers are already in OmniEdu, such as " . $taken->take(5)->join(', ') . '. This import is for students who are not in it yet.';
        }

        $year = $this->year($plan, $school);
        if (!$year) {
            $errors[] = "No academic year covers April {$plan['year']} to March " . ($plan['year'] + 1) . '. Add it under Academic Years first.';
        } elseif (!$year->exists) {
            $changes[] = "Academic year {$year->name} is added.";
        }

        $grades = $this->grades($school);
        $new    = array_diff(array_keys($plan['fees']), $grades->keys()->all());
        if ($new) {
            $changes[] = 'New grade levels: ' . implode(', ', $new) . '.';
        }
        $used = array_intersect(array_keys($plan['fees']), $grades->keys()->all());
        if ($used) {
            $changes[] = 'Grade levels you already have: ' . implode(', ', array_map(fn (string $key) => $key === $grades[$key]->name ? $key : "{$key} goes into {$grades[$key]->name}", $used)) . '.';
        }

        $types = $this->feeTypes($school);
        foreach (self::FEE_TYPES as $fee => $name) {
            if (!$types->has($fee) && FeeType::where('institution_id', $school->id)->where('name', $name)->exists()) {
                $errors[] = "Your fee type {$name} is not monthly and mandatory. Change that under Fee Types, or give it another name.";
            }
        }

        $prices = ClassFee::where('campus_id', $campus->id)->whereIn('grade_level_id', $grades->only(array_keys($plan['fees']))->pluck('id'))->with('feeType')->get();
        $others = $prices->filter(fn (ClassFee $price) => $price->amount > 0 && $price->feeType->frequency === 'monthly' && $price->feeType->is_mandatory
            && !$types->contains('id', $price->fee_type_id));
        if ($others->isNotEmpty()) {
            $errors[] = 'These classes also pay ' . $others->pluck('feeType.name')->unique()->join(', ') . ' every month, which the workbooks do not have. Take the amounts out under Class Fees first.';
        }
        foreach ($types as $fee => $type) {
            foreach ($prices->where('fee_type_id', $type->id) as $price) {
                $grade  = $grades->search(fn (GradeLevel $grade) => $grade->id === $price->grade_level_id);
                $amount = $plan['fees'][$grade][$fee];
                if ((float) $price->amount !== (float) $amount) {
                    $changes[] = "{$type->name} of {$grades[$grade]->name} changes from " . number_format($price->amount) . ' to ' . number_format($amount) . '.';
                }
            }
        }

        return ['errors' => $errors, 'changes' => $changes, 'totals' => $this->totals($plan)];
    }

    /** @return array<string, int|float> the figures that must be the same in the workbooks and, afterwards, in OmniEdu */
    public function totals(array $plan): array
    {
        $students = collect($plan['students']);
        $billed   = OfficeSheets::billed($plan['year'], $plan['months']);

        return [
            'students' => $students->where('active', true)->count(),
            'monthly'  => (float) $students->where('active', true)->sum('fee'),
            'owed'     => (float) $students->where('active', true)->sum(fn (array $student) => count(array_diff($billed, array_keys($student['months']))) * $student['fee']),
            'received' => (float) $students->sum(fn (array $student) => array_sum(array_column($student['months'], 'amount'))),
            'receipts' => $students->flatMap(fn (array $student) => array_column($student['months'], 'receipt'))->unique()->count(),
        ];
    }

    /** @return array<string, int|float> the totals, counted again from what was saved */
    public function run(array $plan, Campus $campus): array
    {
        return DB::transaction(function () use ($plan, $campus) {
            // One import at a time in a school.
            Institution::whereKey($campus->institution_id)->lockForUpdate()->first();
            // Something may have changed since the preview.
            if ($errors = $this->check($plan, $campus)['errors']) {
                $this->refuse($errors[0]);
            }

            $year     = $this->year($plan, $campus->institution);
            $year->save();
            $grades   = $this->saveGrades($plan, $campus);
            $types    = $this->saveFees($plan, $campus, $grades);
            $students = $this->saveStudents($plan, $campus, $grades);
            $this->savePlaces($plan, $campus, $year, $grades, $students);
            $bills = $this->saveBills($plan, $campus, $year, $types, $students);
            $this->savePayments($plan, $campus, $students, $bills);

            return $this->verify($plan, $campus, $students);
        });
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['import' => $message]);
    }

    // ── What the school already has ────────────────────────────────────────────

    /** The school's year that covers the workbooks. A new one, not saved, when the school has none at all. */
    private function year(array $plan, Institution $school): ?AcademicYear
    {
        $years = AcademicYear::where('institution_id', $school->id);

        return (clone $years)->whereDate('start_date', '<=', "{$plan['year']}-04-30")->whereDate('end_date', '>=', ($plan['year'] + 1) . '-03-01')->orderByDesc('is_current')->first()
            ?? ($years->exists() ? null : new AcademicYear(['institution_id' => $school->id, 'name' => $plan['year'] . '-' . ($plan['year'] + 1),
                'start_date' => "{$plan['year']}-04-01", 'end_date' => ($plan['year'] + 1) . '-03-31', 'is_current' => true]));
    }

    /** @return Collection<string, GradeLevel> by the name the workbooks use */
    private function grades(Institution $school): Collection
    {
        return GradeLevel::where('institution_id', $school->id)->orderByDesc('id')->get()->toBase()->keyBy(fn (GradeLevel $grade) => OfficeSheets::gradeKey($grade->name));
    }

    /** @return Collection<string, FeeType> the monthly fee types that can be used as they are */
    private function feeTypes(Institution $school): Collection
    {
        $monthly = FeeType::where('institution_id', $school->id)->where('frequency', 'monthly')->where('is_mandatory', true)->orderBy('id')->get();

        return collect(['tuition' => $monthly->firstWhere('is_tuition', true)] + array_map(
            fn (string $name) => $monthly->where('is_tuition', false)->first(fn (FeeType $type) => strcasecmp($type->name, $name) === 0), array_slice(self::FEE_TYPES, 1)))->filter();
    }

    // ── Saving ─────────────────────────────────────────────────────────────────

    /** @return Collection<string, GradeLevel> */
    private function saveGrades(array $plan, Campus $campus): Collection
    {
        $grades = $this->grades($campus->institution);
        foreach (array_keys($plan['fees']) as $grade) {
            if (!$grades->has($grade)) {
                $grades[$grade] = GradeLevel::create(['institution_id' => $campus->institution_id, 'name' => $grade, 'order' => OfficeSheets::rank($grade)]);
            }
        }

        return $grades;
    }

    /** @return Collection<string, FeeType> */
    private function saveFees(array $plan, Campus $campus, Collection $grades): Collection
    {
        $types = $this->feeTypes($campus->institution);
        foreach (self::FEE_TYPES as $fee => $name) {
            if (!$types->has($fee) && array_sum(array_column($plan['fees'], $fee)) > 0) {
                $types[$fee] = FeeType::create(['institution_id' => $campus->institution_id, 'name' => $name, 'default_amount' => max(array_column($plan['fees'], $fee)),
                    'frequency' => 'monthly', 'is_mandatory' => true, 'is_tuition' => $fee === 'tuition']);
            }
        }
        foreach ($plan['fees'] as $grade => $fees) {
            foreach ($types as $fee => $type) {
                $of = ['campus_id' => $campus->id, 'grade_level_id' => $grades[$grade]->id, 'fee_type_id' => $type->id];
                $fees[$fee] > 0 ? ClassFee::updateOrCreate($of, ['amount' => $fees[$fee]]) : ClassFee::where($of)->delete();
            }
        }

        return $types;
    }

    /** @return Collection<int, Student> by GR number */
    private function saveStudents(array $plan, Campus $campus, Collection $grades): Collection
    {
        $phones  = array_values(array_unique(array_filter(array_column($plan['students'], 'phone'))));
        $known   = ParentGuardian::whereHas('user', fn ($q) => $q->where('institution_id', $campus->institution_id)->whereIn('phone', $phones))->with('user')->get();
        $parents = [];
        $saved   = collect();

        foreach ($plan['students'] as $gr => $row) {
            $student = $this->families->createStudent($campus->institution_id, $campus->id, [
                'name' => $row['name'], 'gender' => $row['gender'], 'date_of_birth' => $row['born'], 'address' => $row['address'] ?: null, 'is_active' => $row['active'],
            ], [
                'student_id' => (string) $gr, 'grade_level_id' => $grades[$row['grade']]->id, 'status' => $row['active'] ? 'active' : 'withdrawn',
                'admission_date' => $row['admitted'], 'b_form_number' => $row['b_form'] ?: null,
                'tuition_discount_percent' => $row['tuition_off'], 'fee_discount_percent' => $row['all_off'],
            ]);
            $saved[$gr] = $student;

            if ($row['father'] !== '') {
                $this->families->attach($student, $parents[$row['family']] ??= $known->first(fn (ParentGuardian $parent) => $parent->user->phone === $row['phone'] && OfficeSheets::sameName($parent->name, $row['father']))
                    ?? $this->families->createGuardian($campus->institution_id, ['name' => $row['father'], 'relation' => 'father',
                        'phone' => $row['phone'], 'emergency_phone' => $row['phone_2'], 'cnic' => $row['cnic'] ?: null]));
            }
        }

        return $saved;
    }

    /** A class with more than one sheet, such as IA and IB, gets its sections. */
    private function savePlaces(array $plan, Campus $campus, AcademicYear $year, Collection $grades, Collection $students): void
    {
        foreach (collect($plan['students'])->where('active', true)->whereNotNull('section')->groupBy(['grade', 'section'], true) as $grade => $sections) {
            foreach ($sections as $name => $rows) {
                $section = ClassSection::firstOrNew(['institution_id' => $campus->institution_id, 'campus_id' => $campus->id,
                    'grade_level_id' => $grades[$grade]->id, 'academic_year_id' => $year->id, 'name' => $name], ['capacity' => 40]);
                $inside  = $section->exists ? $section->activeStudentIds()->count() : 0;
                $section->fill(['capacity' => max($section->capacity, $inside + $rows->count())])->save();
                $section->enrol($rows->keys()->map(fn (int $gr) => $students[$gr]->id), $section->courses()->pluck('id'));
            }
        }
    }

    /** @return array<int, array<string, Invoice>> by GR number, then month */
    private function saveBills(array $plan, Campus $campus, AcademicYear $year, Collection $types, Collection $students): array
    {
        $billed = OfficeSheets::billed($plan['year'], $plan['months']);
        $rows   = [];

        foreach ($plan['students'] as $gr => $row) {
            $fees    = array_filter($plan['fees'][$row['grade']]);
            $amount  = array_sum($fees);
            $onBill  = array_map(fn (string $fee) => ['id' => null, 'tuition' => $fee === 'tuition', 'amount' => $fees[$fee]], array_keys($fees));
            $student = $students[$gr]->setRelation('scholarships', collect());
            // A student who left is billed only for what they paid. The workbooks do not follow what they still owed.
            $months = array_unique([...($row['active'] ? $billed : []), ...array_keys($row['months'])]);
            sort($months);

            foreach ($months as $month) {
                $first = Carbon::parse("{$month}-01");
                $lines = $student->discountsOn($onBill, $first);
                $off   = round(array_sum(array_column($lines, 'amount')), 2);

                $bill = new Invoice(['institution_id' => $campus->institution_id, 'campus_id' => $campus->id, 'student_id' => $student->id, 'academic_year_id' => $year->id,
                    'invoice_number' => 'INV-' . Str::ulid(), 'billing_month' => $first, 'amount' => $amount, 'discount' => $off, 'net_amount' => round($amount - $off, 2),
                    'due_date' => $first->copy()->addDays($campus->institution->challan_due_days - 1),
                    'status' => isset($row['months'][$month]) || $amount <= $off ? 'paid' : 'pending',
                    // The workbooks have no late fines, so a school rule must not add them to these months afterwards.
                    'late_fine_waived' => true]);
                $rows[] = $bill->getAttributes() + ['discount_lines' => $lines ? json_encode($lines) : null, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        $this->insert(Invoice::class, $rows);

        $numbers = $students->mapWithKeys(fn (Student $student, int $gr) => [$student->id => $gr]);
        $bills   = $items = [];
        foreach ($students->pluck('id')->chunk(500) as $ids) {
            foreach (Invoice::whereIn('student_id', $ids)->get() as $bill) {
                $gr = $numbers[$bill->student_id];
                $bills[$gr][$bill->billing_month->format('Y-m')] = $bill;
                foreach (array_filter($plan['fees'][$plan['students'][$gr]['grade']]) as $fee => $amount) {
                    $items[] = ['invoice_id' => $bill->id, 'fee_type_id' => $types[$fee]->id, 'name' => $types[$fee]->name, 'amount' => $amount];
                }
            }
        }
        $this->insert(InvoiceItem::class, $items);

        return $bills;
    }

    private function savePayments(array $plan, Campus $campus, Collection $students, array $bills): void
    {
        $lines = collect($plan['students'])->flatMap(fn (array $row, int $gr) => collect($row['months'])->map(fn (array $paid, string $month) => $paid + ['gr' => $gr, 'month' => $month])->values())
            // In the order of the book, so the number suggested next follows the last receipt.
            ->sortBy([['day', 'asc'], ['receipt', 'asc'], ['gr', 'asc'], ['month', 'asc']])->values();

        $have     = BookReceipt::where('campus_id', $campus->id)->pluck('id', 'number');
        $numbers  = $lines->pluck('receipt')->unique();
        if (($twice = $numbers->filter(fn (int $number) => $have->has($number)))->isNotEmpty()) {
            $this->refuse("Book receipt {$twice->first()} is already used in OmniEdu.");
        }
        $this->insert(BookReceipt::class, $numbers->map(fn (int $number) => ['campus_id' => $campus->id, 'number' => $number, 'created_at' => now(), 'updated_at' => now()])->all());
        $have = BookReceipt::where('campus_id', $campus->id)->pluck('id', 'number');

        $rows = $groups = $places = [];
        foreach ($lines as $line) {
            $place  = $places[$line['receipt']] = ($places[$line['receipt']] ?? 0) + 1;
            $rows[] = ['invoice_id' => $bills[$line['gr']][$line['month']]->id, 'book_receipt_id' => $have[$line['receipt']],
                // One receipt for each child and number, as in the book.
                'group_id' => $groups["{$line['receipt']}/{$line['gr']}/{$line['day']}"] ??= (string) Str::ulid(),
                'transaction_id' => "BOOK-{$campus->id}-{$line['receipt']}" . ($place > 1 ? "/{$place}" : ''),
                'amount' => $line['amount'], 'currency' => $campus->institution->currency, 'status' => 'success', 'gateway' => 'cash',
                'paid_at' => "{$line['day']} 00:00:00", 'created_at' => now(), 'updated_at' => now()];
        }
        $this->insert(Payment::class, $rows);
    }

    private function insert(string $model, array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            $model::insert($chunk);
        }
    }

    // ── Proof ──────────────────────────────────────────────────────────────────

    /** Counts everything again from the database, the way OmniEdu's own pages do. Any difference undoes the import. */
    private function verify(array $plan, Campus $campus, Collection $students): array
    {
        $ids    = $students->pluck('id');
        $active = Student::whereIn('id', $ids)->where('status', 'active')->with(['scholarships', 'optionalFees'])->get();
        $prices = $this->challans->monthlyPrices([$campus->id]);
        $next   = Carbon::create($plan['year'], 4)->addMonths($plan['months']);
        $paid   = fn () => Payment::whereHas('invoice', fn ($q) => $q->whereIn('student_id', $ids))->where('status', 'success');

        $saved = [
            'students' => $active->count(),
            // What the next challans will ask for.
            'monthly'  => round($active->sum(fn (Student $student) => $this->challans->preview($student, $next, $prices)['net']), 2),
            'owed'     => round(Invoice::whereIn('student_id', $ids)->unpaid()->withPaid()->get()->sum(fn (Invoice $bill) => $bill->amountDue()), 2),
            'received' => round((float) $paid()->sum('amount'), 2),
            'receipts' => $paid()->distinct()->count('book_receipt_id'),
        ];

        foreach ($this->totals($plan) as $name => $expected) {
            if (abs($saved[$name] - $expected) >= 0.01) {
                $this->refuse('Nothing was saved, because the totals did not agree afterwards: ' . str_replace('_', ' ', $name) . ' should be ' . number_format($expected) . ' and came to ' . number_format($saved[$name]) . '.');
            }
        }

        return $saved;
    }
}
