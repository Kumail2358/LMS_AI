<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\Payslip;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Money in and money out, counted on the day it was received or paid. */
class FinanceReport
{
    /** @return array{income: Collection<string, float>, expenses: Collection<string, float>, salaries: float, totalIn: float, totalOut: float} */
    public function month(User $viewer, Carbon $month, ?int $campusId): array
    {
        [$from, $to] = [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()];

        $income = $this->fees($viewer, $campusId, $from, $to)->selectRaw('gateway, sum(amount) as total')->groupBy('gateway')->get()
            ->mapWithKeys(fn (Payment $row) => [$row->method_label => (float) $row->total])->sortDesc();
        $expenses = $this->expenses($viewer, $campusId, $from, $to)->selectRaw('expense_category_id, sum(amount) as total')->groupBy('expense_category_id')->with('category')->get()
            ->mapWithKeys(fn (Expense $row) => [$row->category->name => (float) $row->total])->sortDesc();
        $salaries = (float) $this->salaries($viewer, $campusId, $from, $to)->sum('net');

        return ['income' => $income, 'expenses' => $expenses, 'salaries' => $salaries,
            'totalIn' => round($income->sum(), 2), 'totalOut' => round($expenses->sum() + $salaries, 2)];
    }

    /** @return array<int, array{month: Carbon, in: float, out: float}> twelve months, ending with $last */
    public function year(User $viewer, Carbon $last, ?int $campusId): array
    {
        $from = $last->copy()->startOfMonth()->subMonths(11);
        $to   = $last->copy()->endOfMonth();
        $in   = $this->byMonth($this->fees($viewer, $campusId, $from, $to), 'paid_at', 'amount');
        $out  = $this->byMonth($this->expenses($viewer, $campusId, $from, $to), 'spent_on', 'amount');
        $paid = $this->byMonth($this->salaries($viewer, $campusId, $from, $to), 'paid_on', 'net');

        return array_map(function (int $offset) use ($from, $in, $out, $paid) {
            $month = $from->copy()->addMonths($offset);
            $key   = $month->format('Y-m');

            return ['month' => $month, 'in' => round($in[$key] ?? 0, 2), 'out' => round(($out[$key] ?? 0) + ($paid[$key] ?? 0), 2)];
        }, range(0, 11));
    }

    /** @return Collection<string, float> what was spent, salaries included, by day such as "2026-12-31" */
    public function spentByDay(User $viewer, ?int $campusId, Carbon $from, Carbon $to): Collection
    {
        $days = $this->byDay($this->expenses($viewer, $campusId, $from, $to), 'spent_on', 'amount')
            ->concat($this->byDay($this->salaries($viewer, $campusId, $from, $to), 'paid_on', 'net'));

        return $days->groupBy('day')->map(fn ($rows) => round($rows->sum('total'), 2));
    }

    /** Fee payments received, by the day they came in. */
    public function fees(User $viewer, ?int $campusId, Carbon $from, Carbon $to): Builder
    {
        return Payment::where('status', 'success')->whereBetween('paid_at', [$from, $to])
            ->whereHas('invoice', fn ($q) => $q->forStaff($viewer)->when($campusId, fn ($q) => $q->where('campus_id', $campusId)));
    }

    private function expenses(User $viewer, ?int $campusId, Carbon $from, Carbon $to): Builder
    {
        return Expense::forStaff($viewer)->valid()->when($campusId, fn ($q) => $q->where('campus_id', $campusId))
            ->whereDate('spent_on', '>=', $from)->whereDate('spent_on', '<=', $to);
    }

    private function salaries(User $viewer, ?int $campusId, Carbon $from, Carbon $to): Builder
    {
        return Payslip::where('status', 'paid')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)
            ->whereIn('user_id', User::forStaff($viewer)->when($campusId, fn ($q) => $q->where('campus_id', $campusId))->select('id'));
    }

    /** Added up by day in the database, then by month here, because databases name months differently. */
    private function byMonth(Builder $query, string $date, string $amount): Collection
    {
        return $this->byDay($query, $date, $amount)
            ->groupBy(fn ($row) => substr($row->day, 0, 7))->map(fn ($rows) => $rows->sum('total'));
    }

    private function byDay(Builder $query, string $date, string $amount): Collection
    {
        return $query->toBase()->selectRaw("date({$date}) as day, sum({$amount}) as total")->groupByRaw("date({$date})")->get();
    }
}
