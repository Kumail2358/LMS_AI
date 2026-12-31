<?php

namespace App\Services;

use App\Models\FeeType;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Fee money received, divided over the fees it paid: how much was tuition, annual charges and so on. */
class FeeCollection
{
    public function __construct(private FinanceReport $report) {}

    /** @return Collection<int, array{payment: Payment, day: string, fees: array<string, float>}> in the order the payments were entered */
    public function between(User $viewer, ?int $campusId, Carbon $from, Carbon $to): Collection
    {
        $rows = collect();

        // In parts, because a year holds thousands of payments.
        $this->report->fees($viewer, $campusId, $from, $to)
            ->with(['invoice.items.feeType', 'invoice.feeType', 'invoice.payments'])
            ->chunkById(500, function ($payments) use ($rows) {
                foreach ($payments as $payment) {
                    $rows->push(['payment' => $payment, 'day' => $payment->paid_at->format('Y-m-d'), 'fees' => $payment->invoice->shareOut($payment)]);
                }
                $payments->each(fn (Payment $payment) => $payment->invoice->unsetRelations());
            });

        return $rows;
    }

    /**
     * The fees that received money, in the order of the school's fee types.
     *
     * @return string[]
     */
    public static function columns(User $viewer, Collection $rows): array
    {
        $paid  = $rows->flatMap(fn (array $row) => array_keys($row['fees']))->unique();
        $known = FeeType::where('institution_id', $viewer->institution_id)->orderBy('id')->pluck('name');

        return $known->intersect($paid)->concat($paid->diff($known)->sort())->unique()->values()->all();
    }

    /** @return array<string, float> the total of each fee */
    public static function totals(Collection $rows, array $columns): array
    {
        return collect($columns)->mapWithKeys(fn (string $fee) => [$fee => round($rows->sum(fn (array $row) => $row['fees'][$fee] ?? 0), 2)])->all();
    }
}
