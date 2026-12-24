<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Finds the challan behind a 1BILL number and records what was paid. It knows nothing about how a
 * payment partner words its messages: that is in the partner's controller.
 */
class OneBill
{
    /** The challan, with its late fine worked out for today. Null when the school has no such number. */
    public function find(Institution $school, string $reference): ?Invoice
    {
        return DB::transaction(function () use ($school, $reference) {
            $invoice = $this->locked($school, $reference);
            $invoice?->updateLateFine(today());

            return $invoice;
        });
    }

    /**
     * Safe to repeat: a report that arrives twice is recorded once. The money has already left the
     * family's account, so what cannot be matched is kept for the office and never refused.
     */
    public function record(Institution $school, string $reference, string $bankReference, Carbon $paidAt, float $amount, ?string $bank, bool $isTest): OnlinePayment
    {
        return DB::transaction(function () use ($school, $reference, $bankReference, $paidAt, $amount, $bank, $isTest) {
            $report = OnlinePayment::createOrFirst(
                ['institution_id' => $school->id, 'reference' => $reference, 'bank_reference' => $bankReference, 'paid_at' => $paidAt],
                ['amount' => $amount, 'bank' => $bank, 'status' => $isTest ? 'test' : 'review'],
            );
            if (!$report->wasRecentlyCreated || $isTest) {
                return $report;
            }

            $invoice = $this->locked($school, $reference);
            if (!$invoice) {
                $report->update(['problem' => 'No challan has this number.']);

                return $report;
            }

            // The fine is judged by the day the family paid, not the day the report arrived.
            $invoice->updateLateFine($paidAt);
            $due  = in_array($invoice->status, Invoice::UNPAID, true) ? $invoice->amountDue() : 0.0;
            $used = min($amount, $due);

            if ($used > 0) {
                $payment = $invoice->payments()->create([
                    'transaction_id' => "1BILL-{$report->id}-{$bankReference}",
                    'amount'         => $used,
                    'currency'       => $school->currency,
                    'status'         => 'success',
                    'gateway'        => '1bill',
                    'paid_at'        => $paidAt,
                ]);
                $invoice->update(['status' => $invoice->amountDue() <= 0 ? 'paid' : 'partial']);
            }

            $extra = round($amount - $used, 2);
            $report->update([
                'invoice_id' => $invoice->id,
                'payment_id' => $payment->id ?? null,
                'status'     => $extra > 0 ? 'review' : 'matched',
                'problem'    => match (true) {
                    $extra <= 0 => null,
                    $used > 0   => $school->formatMoney($extra) . ' more than the challan needed.',
                    default     => 'This challan had nothing left to pay.',
                },
            ]);

            return $report;
        });
    }

    private function locked(Institution $school, string $reference): ?Invoice
    {
        $id = Invoice::idFromReference($reference);

        return $id ? Invoice::where('institution_id', $school->id)->whereKey($id)->lockForUpdate()->first() : null;
    }
}
