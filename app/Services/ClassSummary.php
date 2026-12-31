<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\User;
use App\Support\FigureTable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** One line for each class: how many students, what they should pay a month, and what they owe. */
class ClassSummary
{
    /** Column names, by what is counted. Those marked true are shown only when there is something in them. */
    private const COUNTS = [
        'male' => ['Boys', false], 'female' => ['Girls', false], 'nogender' => ['Boy or girl not entered', true], 'all' => ['Students', false],
        'old' => ['Old', false], 'new' => ['New', false], 'nodate' => ['Admission date not entered', true],
        'full' => ['Full fee', false], 'half' => ['Half fee', false], 'other' => ['Other discount', true], 'free' => ['Free', true],
    ];

    public function __construct(private ChallanRun $challans) {}

    public function table(User $viewer, ?int $campusId, ?AcademicYear $year): FigureTable
    {
        $starts   = ClassFeeSheet::months($year)->first();
        $students = Student::forStaff($viewer)->when($campusId, fn ($q) => $q->where('campus_id', $campusId))->where('status', 'active')
            ->with(['user', 'gradeLevel', 'campus', 'optionalFees', 'scholarships',
                'enrollments' => fn ($q) => $q->where('status', 'active')->whereHas('classSection', fn ($q) => $q->where('academic_year_id', $year?->id))->with('classSection')])
            ->get();
        $owed    = $this->owed($viewer, $campusId);
        $prices  = $this->challans->monthlyPrices($students->pluck('campus_id')->unique()->all());
        $several = $students->unique('campus_id')->count() > 1;

        $classes = $students->toBase()->map(fn (Student $student) => $this->describe($student, $starts, $prices) + ['owed' => $owed->get($student->id, 0.0)])
            ->groupBy(fn (array $row) => "{$row['student']->campus_id}|{$row['student']->grade_level_id}|{$row['section']?->id}")
            ->sortBy(fn (Collection $rows) => [$rows[0]['student']->campus_id, $rows[0]['student']->gradeLevel->order ?? PHP_INT_MAX, $rows[0]['section']->name ?? ''])
            ->values();

        $everyone = $classes->flatten(1);
        $columns  = array_filter(self::COUNTS, fn (array $column, string $key) => !$column[1] || $everyone->contains(fn (array $row) => in_array($key, $row['counts'], true)), ARRAY_FILTER_USE_BOTH);
        $figures  = fn (Collection $rows) => [
            ...array_map(fn (string $key) => $rows->filter(fn (array $row) => in_array($key, $row['counts'], true))->count(), array_keys($columns)),
            round($rows->sum('fee'), 2), round($rows->sum('owed'), 2),
        ];

        $split = $students->filter(fn (Student $student) => $student->enrollments->isNotEmpty())->pluck('grade_level_id')->flip();
        $lines = $classes->map(function (Collection $rows) use ($figures, $several, $year, $split) {
            ['student' => $student, 'section' => $section] = $rows[0];
            $name = trim(($student->gradeLevel->name ?? 'No class') . ' ' . $section?->name)
                . (!$section && $split->has($student->grade_level_id) ? ', no section' : '') . ($several ? ", {$student->campus?->name}" : '');
            $key  = $section ? "s{$section->id}" : ($student->grade_level_id ? "g{$student->grade_level_id}" : null);

            return [$key ? [$name, route('admin.fees.sheet', array_filter(['class' => $key, 'year' => $year?->id]))] : $name, ...$figures($rows)];
        })->all();

        $total = $figures($everyone);
        $left  = round($owed->except($students->modelKeys())->sum(), 2);
        if ($left > 0) {
            $lines[] = ['Students who left', ...array_fill(0, count($columns) + 1, null), $left];
            $total[array_key_last($total)] = round(end($total) + $left, 2);
        }

        return new FigureTable(['Class', ...array_column($columns, 0), 'Fee for a month', 'Owed now'], $lines, [['Total', ...$total]]);
    }

    /** Which columns a student counts in, and what a challan would be for them today. */
    private function describe(Student $student, Carbon $starts, Collection $prices): array
    {
        $challan = $this->challans->preview($student, today(), $prices);
        $isHalf  = (float) $student->tuition_discount_percent === 50.0;

        return ['student' => $student, 'section' => $student->enrollments->first()?->classSection, 'fee' => $challan['net'], 'counts' => [
            'all',
            in_array($student->user->gender, ['male', 'female'], true) ? $student->user->gender : 'nogender',
            match (true) {
                $student->admission_date === null       => 'nodate',
                $student->admission_date->gte($starts)  => 'new',
                default                                 => 'old',
            },
            match (true) {
                $challan['discounts'] && $challan['net'] <= 0 => 'free',
                $isHalf && count($challan['discounts']) <= 1  => 'half',
                (bool) $challan['discounts']                  => 'other',
                default                                       => 'full',
            },
        ]];
    }

    /** @return Collection<int, float> by student */
    private function owed(User $viewer, ?int $campusId): Collection
    {
        // By the student's campus, like the class lines, so the columns belong together.
        return Invoice::unpaid()->withPaid()
            ->whereIn('student_id', Student::forStaff($viewer)->when($campusId, fn ($q) => $q->where('campus_id', $campusId))->select('id'))
            ->get()->toBase()->groupBy('student_id')->map(fn (Collection $bills) => round($bills->sum(fn (Invoice $bill) => $bill->amountDue()), 2));
    }
}
