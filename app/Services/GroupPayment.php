<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** One amount received at the office for several of a student's unpaid bills. */
class GroupPayment
{
    /**
     * Pays the bills oldest first. A bill cannot be picked while an earlier one is left out.
     *
     * @param int[] $invoiceIds
     * @return Collection<int, Payment> one for each bill that received money
     */
    public function record(Student $student, array $invoiceIds, float $amount, string $method, ?string $reference, Carbon $paidAt, User $cashier): Collection
    {
        return DB::transaction(function () use ($student, $invoiceIds, $amount, $method, $reference, $paidAt, $cashier) {
            // Locked, so two cashiers cannot record the same balance twice.
            $unpaid = Invoice::inPayingOrder($student->invoices()->unpaid()->orderBy('id')->lockForUpdate()->get());
            $picked = $unpaid->take(count($invoiceIds));

            if ($picked->pluck('id')->sort()->values()->all() !== collect($invoiceIds)->sort()->values()->all()) {
                $this->refuse('invoice_ids', collect($invoiceIds)->diff($unpaid->pluck('id'))->isEmpty()
                    ? 'Earlier vouchers have to be paid first. Tick every voucher before the last one you chose.'
                    : 'One of these vouchers has just been paid or removed. Check the list and try again.');
            }

            // Fines are judged by the day the money came in, not the day it is typed in.
            $picked->each(fn (Invoice $invoice) => $invoice->updateLateFine($paidAt));
            $due = round($picked->sum(fn (Invoice $invoice) => $invoice->amountDue()), 2);

            if ($amount > $due) {
                $this->refuse('amount', "The amount is more than the {$student->institution->formatMoney($due)} due on these vouchers for that date.");
            }

            $payments = collect();
            $group    = (string) Str::ulid();
            $left     = $amount;

            foreach ($picked as $invoice) {
                $used = min($left, $invoice->amountDue());

                if ($used > 0) {
                    $number = $payments->count() + 1;
                    // The column is unique, so the second bill onwards adds its place to the reference.
                    $transactionId = ($reference ?? "TXN-{$group}") . ($number > 1 ? "/{$number}" : '');
                    if (Payment::where('transaction_id', $transactionId)->exists()) {
                        $this->refuse('transaction_id', 'This reference number has already been used.');
                    }

                    $payments->push($invoice->payments()->create([
                        'group_id'       => $group,
                        'processed_by'   => $cashier->id,
                        'transaction_id' => $transactionId,
                        'amount'         => $used,
                        'currency'       => $student->institution->currency,
                        'status'         => 'success',
                        'gateway'        => $method,
                        'paid_at'        => $paidAt,
                    ]));
                    $left = round($left - $used, 2);
                }

                if ($invoice->amountDue() <= 0) {
                    $invoice->update(['status' => 'paid']);
                } elseif ($used > 0) {
                    $invoice->update(['status' => 'partial']);
                }
            }

            return $payments;
        });
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
