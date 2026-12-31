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

/** One amount received at the office for several unpaid bills of a student, or of the children of one family. */
class GroupPayment
{
    public function __construct(private ReceiptBook $book) {}

    /**
     * Pays the bills oldest first. A bill cannot be picked while an earlier one is left out.
     *
     * @param int[] $invoiceIds
     * @param ?float $amount null pays the bills in full
     * @param int $earlier how many payments already use this reference, when a family pays together
     * @param ?int $bookNumber the number of the paper receipt, if one was written
     * @return Collection<int, Payment> one for each bill that received money
     */
    public function record(Student $student, array $invoiceIds, ?float $amount, string $method, ?string $reference, Carbon $paidAt, User $cashier, int $earlier = 0, ?int $bookNumber = null): Collection
    {
        return DB::transaction(function () use ($student, $invoiceIds, $amount, $method, $reference, $paidAt, $cashier, $earlier, $bookNumber) {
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

            $amount ??= $due;

            if ($amount > $due) {
                $this->refuse('amount', "The amount is more than the {$student->institution->formatMoney($due)} due on these vouchers for that date.");
            }

            $payments = collect();
            $group    = (string) Str::ulid();
            $left     = $amount;

            foreach ($picked as $invoice) {
                $used = min($left, $invoice->amountDue());

                if ($used > 0) {
                    $number = $earlier + $payments->count() + 1;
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

            if ($bookNumber && $payments->isNotEmpty()) {
                $this->book->assign($payments, $student->campus_id, $bookNumber, "book_numbers.{$student->id}");
            }

            return $payments;
        });
    }

    /**
     * One amount for several children. Each child gets a group of their own, and so a receipt of their own.
     *
     * @param Collection<int, array{student: Student, invoice_ids: int[], book_number: ?int}> $children
     * @return Collection<int, Collection<int, Payment>> the payments of each child
     */
    public function recordFamily(Collection $children, float $amount, string $method, ?string $reference, Carbon $paidAt, User $cashier): Collection
    {
        return DB::transaction(function () use ($children, $amount, $method, $reference, $paidAt, $cashier) {
            $receipts = collect();

            // Always in the same order, so two cashiers cannot each wait for the other's child.
            foreach ($children->sortBy('student.id') as $child) {
                $receipts->push($this->record($child['student'], $child['invoice_ids'], null, $method, $reference, $paidAt, $cashier,
                    // A reference made here is already different for each child.
                    $reference === null ? 0 : $receipts->flatten()->count(), $child['book_number']));
            }

            $due = round($receipts->flatten()->sum('amount'), 2);
            if (round($amount, 2) !== $due) {
                $this->refuse('amount', "The vouchers of these children come to {$children->first()['student']->institution->formatMoney($due)} for that date. To take a different amount, pay for one child at a time.");
            }

            return $receipts;
        });
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
