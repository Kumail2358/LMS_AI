<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\Payslip;
use App\Models\Salary;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Works out each month's pay from salaries, attendance and leave. */
class Payroll
{
    public function __construct(private readonly StaffRegister $register, private readonly Messenger $messenger)
    {
    }

    /**
     * Make or refresh the drafts of a month. Final and paid payslips, and lines added by hand, are kept.
     *
     * @return int how many drafts there are now
     */
    public function prepare(User $manager, Carbon $month): int
    {
        return DB::transaction(function () use ($manager, $month) {
            $this->lock($manager->institution);
            $salaries = $this->salariesFor($manager, $month);
            $worked   = $this->workOut($manager->institution, $salaries, $month);
            $existing = $this->payslips($manager, $month)->keyBy('user_id');
            $drafts   = 0;

            foreach ($worked as $userId => $pay) {
                $slip = $existing[$userId] ?? new Payslip(['institution_id' => $manager->institution_id, 'user_id' => $userId, 'month' => $month]);
                if ($slip->status === 'draft') {
                    $slip->fill($pay + ['updated_by' => $manager->id])->addUp()->save();
                    $drafts++;
                }
            }
            // People whose salary was removed, or who had already left.
            $existing->where('status', 'draft')->whereNotIn('user_id', $worked->keys())->each->delete();

            return $drafts;
        });
    }

    /**
     * Lock the drafts of a month. If attendance, leave or salaries changed since they were made,
     * the drafts are refreshed instead, so nobody approves an amount they have not seen.
     *
     * @return array{final: int, changed: string[], negative: string[]}
     */
    public function finalise(User $manager, Carbon $month): array
    {
        return DB::transaction(function () use ($manager, $month) {
            $before = $this->drafts($manager, $month)->mapWithKeys(fn (Payslip $slip) => [$slip->user_id => $slip->net]);
            $this->prepare($manager, $month);
            $drafts  = $this->drafts($manager, $month);
            $changed = $drafts->filter(fn (Payslip $slip) => ($before[$slip->user_id] ?? null) !== $slip->net);
            $gone    = $before->diffKeys($drafts->keyBy('user_id'));
            $minus   = $drafts->filter(fn (Payslip $slip) => $slip->net < 0);
            $result  = ['final' => 0, 'changed' => [...$changed->pluck('user.name'), ...User::whereKey($gone->keys())->pluck('name')], 'negative' => $minus->pluck('user.name')->all()];

            if ($result['changed'] || $result['negative']) {
                return $result;
            }

            $drafts->each->update(['status' => 'final', 'updated_by' => $manager->id]);
            $this->messenger->send($manager->institution, 'payroll', $drafts->map(fn (Payslip $slip) => [
                'student' => null, 'users' => collect([$slip->user]), 'title' => 'Payslip ready', 'body' => "Your payslip for {$month->format('F Y')} is ready under My Payslips.",
            ]));

            return ['final' => $drafts->count()] + $result;
        });
    }

    /** @return Collection<int, Payslip> payslips of a month that a manager may see */
    public function payslips(User $manager, Carbon $month): Collection
    {
        return Payslip::whereIn('user_id', User::forStaff($manager)->select('id'))->whereDate('month', $month)->with('user.role', 'user.campus')->get()->sortBy('user.name')->values();
    }

    /** One change to a school's payroll at a time. */
    public function lock(Institution $school): void
    {
        Institution::whereKey($school->id)->lockForUpdate()->first();
    }

    private function drafts(User $manager, Carbon $month): Collection
    {
        return $this->payslips($manager, $month)->where('status', 'draft');
    }

    /** Salaries of people employed for at least one day of the month. */
    private function salariesFor(User $manager, Carbon $month): Collection
    {
        $end   = $month->copy()->endOfMonth()->startOfDay();
        $staff = $this->register->staff($manager, $month, $end)->modelKeys();

        return Salary::whereIn('user_id', User::forStaff($manager)->staff()->select('id'))
            // An account that was switched off counts for the months it worked, or up to its last day.
            ->where(fn ($q) => $q->whereIn('user_id', $staff)->orWhereDate('ends_on', '>=', $month))
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $end))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $month))
            ->get();
    }

    /** @return Collection<int, array{lines: array, days: array, account: ?string}> by user id */
    private function workOut(Institution $school, Collection $salaries, Carbon $month): Collection
    {
        $end     = $month->copy()->endOfMonth()->startOfDay();
        $marked  = $this->register->days($school, $salaries->pluck('user_id')->all(), $month, $end);
        $working = $school->workingDays($month, $end);

        return $salaries->mapWithKeys(function (Salary $salary) use ($school, $month, $end, $marked, $working) {
            $from  = $salary->starts_on?->max($month) ?? $month;
            $to    = $salary->ends_on?->min($end) ?? $end;
            $share = ((int) $from->diffInDays($to) + 1) / $month->daysInMonth;
            $days  = $this->countDays($marked[$salary->user_id], array_filter($working, fn (string $date) => $date >= $from->toDateString() && $date <= $to->toDateString()));
            $part  = $share < 1 ? ' (' . $from->format('d M') . ' to ' . $to->format('d M') . ')' : '';

            $lines = [['label' => 'Basic salary' . $part, 'amount' => round($salary->basic * $share)]];
            foreach (collect($salary->items)->where('kind', 'allowance') as $item) {
                $lines[] = ['label' => $item['name'] . $part, 'amount' => round($item['amount'] * $share)];
            }

            // Never more than the person earned this month.
            $earned = array_sum(array_column($lines, 'amount'));
            $rate   = $salary->gross() / $school->payroll_days;
            foreach ($this->unpaidDays($school, $days) as $label => $count) {
                $amount  = min($earned, round($rate * $count));
                $earned -= $amount;
                $lines[] = ['label' => "{$label}: {$count} day(s)", 'amount' => -$amount];
            }
            foreach (collect($salary->items)->where('kind', 'deduction') as $item) {
                $lines[] = ['label' => $item['name'], 'amount' => -$item['amount']];
            }

            return [$salary->user_id => ['lines' => array_values(array_filter($lines, fn (array $line) => $line['amount'] != 0)), 'days' => $days, 'account' => $salary->account]];
        });
    }

    /** @param string[] $dates school days in the time the person was employed */
    private function countDays(Collection $marked, array $dates): array
    {
        $count = ['working' => count($dates), 'present' => 0, 'late' => 0, 'half_day' => 0, 'absent' => 0, 'leave' => 0, 'unmarked' => 0, 'absence' => 0.0, 'unpaid_leave' => 0.0];

        foreach ($dates as $date) {
            $day    = $marked[$date] ?? null;
            $status = $day['status'] ?? null;
            $leave  = $day['leave'] ?? null;
            $count[$status ?? 'unmarked']++;

            // How much of the day was missed, and how much of that a leave request covers.
            $missed  = ['absent' => 1, 'leave' => 1, 'half_day' => 0.5][$status] ?? ($status === null && $leave ? 0.5 : 0);
            $covered = $leave ? min($missed, $leave->is_half_day ? 0.5 : 1) : 0;

            $count['absence'] += $missed - $covered;
            if ($leave && !$leave->type->is_paid) {
                $count['unpaid_leave'] += $covered;
            }
        }

        return $count;
    }

    /** @return array<string, float> days to take off, by reason */
    private function unpaidDays(Institution $school, array $days): array
    {
        return array_filter([
            'Absent'       => $days['absence'],
            'Unpaid leave' => $days['unpaid_leave'],
            'Late arrival' => $school->payroll_lates_per_day ? intdiv($days['late'], $school->payroll_lates_per_day) : 0,
        ]);
    }
}
