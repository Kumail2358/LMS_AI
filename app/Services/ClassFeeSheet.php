<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** A class's fees for a school year: a row for each student, a column for each month, like the office's fee register. */
class ClassFeeSheet
{
    /**
     * The months of the school year. A school that has not entered its years gets April to March.
     *
     * @return Collection<int, Carbon>
     */
    public static function months(?AcademicYear $year): Collection
    {
        $first = $year?->start_date->copy()->startOfMonth() ?? today()->subMonthsNoOverflow(3)->startOfYear()->addMonths(3);
        $last  = $year?->end_date->copy()->startOfMonth() ?? $first->copy()->addMonths(11);
        $count = min(12, max(1, ($last->year - $first->year) * 12 + $last->month - $first->month + 1));

        return collect(range(0, $count - 1))->map(fn (int $offset) => $first->copy()->addMonths($offset));
    }

    /**
     * @param Collection<int, Carbon> $months
     * @return array{rows: Collection<int, array>, totals: Collection<string, array{paid: float, due: float}>, earlier: float, due: float}
     */
    public function build(User $viewer, ClassSection|GradeLevel $class, Collection $months): array
    {
        $students = $this->students($viewer, $class, $months)->with(['user', 'guardians.user'])->get();
        $end      = $months->last()->copy()->endOfMonth();
        // Bills made by hand count towards the month they are due, as everywhere else.
        $bills    = Invoice::whereIn('student_id', $students->modelKeys())->where('status', '!=', 'waived')
            ->where(fn ($q) => $this->between($q, null, $end))
            ->where(fn ($q) => $q->unpaid()->orWhere(fn ($q) => $this->between($q, $months->first(), $end)))
            ->withPaid()->with(['payments' => fn ($q) => $q->where('status', 'success')->with('bookReceipt')->orderBy('id')])->get();
        // One receipt for several months shows the same number under each of them.
        $receipts = Payment::whereIn('group_id', $bills->flatMap->payments->pluck('group_id')->filter()->unique())
            ->where('status', 'success')->groupBy('group_id')->selectRaw('group_id, min(id) as id')->pluck('id', 'group_id');
        $bills    = $bills->groupBy('student_id');

        // Admission numbers are read as numbers, so 980 comes before 1125.
        $rows = $students->sortBy('student_id', SORT_NATURAL | SORT_FLAG_CASE)->values()->toBase()->map(function (Student $student) use ($bills, $receipts, $months) {
            $byMonth = $bills->get($student->id, collect())->groupBy(fn (Invoice $bill) => $bill->month()->format('Y-m'));
            $cells   = $months->mapWithKeys(fn (Carbon $month) => [$month->format('Y-m') => $this->cell($byMonth->get($month->format('Y-m')), $receipts)]);
            $earlier = round($byMonth->filter(fn ($bills, string $month) => $month < $months->first()->format('Y-m'))->flatten()->sum(fn (Invoice $bill) => $bill->amountDue()), 2);

            return [
                'student' => $student,
                'parent'  => $student->guardians->sortByDesc('pivot.is_primary')->first()?->user->name,
                'cells'   => $cells,
                'earlier' => $earlier,
                'months'  => $cells->filter(fn (?array $cell) => $cell && $cell['due'] > 0)->count(),
                'due'     => round($earlier + $cells->sum(fn (?array $cell) => $cell['due'] ?? 0), 2),
            ];
        });

        return [
            'rows'    => $rows,
            'totals'  => $months->mapWithKeys(fn (Carbon $month) => [$month->format('Y-m') => [
                'paid' => round($rows->sum(fn (array $row) => $row['cells'][$month->format('Y-m')]['paid'] ?? 0), 2),
                'due'  => round($rows->sum(fn (array $row) => $row['cells'][$month->format('Y-m')]['due'] ?? 0), 2),
            ]]),
            'earlier' => round($rows->sum('earlier'), 2),
            'due'     => round($rows->sum('due'), 2),
        ];
    }

    /** @return ?array{paid: float, due: float, receipts: array<int, string>} receipt numbers by payment id, or null when nothing was billed */
    private function cell(?Collection $bills, Collection $receipts): ?array
    {
        if (!$bills) {
            return null;
        }

        return [
            'paid'     => round($bills->sum(fn (Invoice $bill) => $bill->amountPaid()), 2),
            'due'      => round($bills->sum(fn (Invoice $bill) => $bill->amountDue()), 2),
            'receipts' => $bills->flatMap->payments
                ->mapWithKeys(function (Payment $payment) use ($receipts) {
                    $first = $payment->group_id ? (int) $receipts[$payment->group_id] : $payment->id;

                    return [$first => (string) ($payment->bookReceipt->number ?? Payment::numberFor($first))];
                })->sortKeys()->all(),
        ];
    }

    /** The students of the section, or everyone in the class now and those who left it owing money. */
    private function students(User $viewer, ClassSection|GradeLevel $class, Collection $months): Builder
    {
        $query = Student::forStaff($viewer);

        if ($class instanceof ClassSection) {
            // "completed" keeps last year's sheet readable after the class is promoted.
            return $query->whereHas('enrollments', fn ($q) => $q->where('class_section_id', $class->id)->whereIn('status', ['active', 'completed']));
        }

        return $query->where('grade_level_id', $class->id)->where(fn ($q) => $q->where('status', 'active')
            ->orWhereHas('invoices', fn ($q) => $q->unpaid()->where(fn ($q) => $this->between($q, null, $months->last()->copy()->endOfMonth()))));
    }

    private function between(Builder $query, ?Carbon $from, Carbon $to): void
    {
        foreach (['billing_month', 'due_date'] as $column) {
            $query->orWhere(fn ($q) => $q->whereDate($column, '<=', $to)
                ->when($from, fn ($q) => $q->whereDate($column, '>=', $from))
                ->when($column === 'due_date', fn ($q) => $q->whereNull('billing_month')));
        }
    }
}
