<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\OfflineCounter;
use App\Models\OfflinePayment;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fees taken without internet. The family has already paid, so nothing sent here is refused: a payment that no
 * longer fits the vouchers is kept for the office to look at.
 */
class OfflineFees
{
    public function __construct(private GroupPayment $payments) {}

    /** Makes a computer the one of its campus that takes fees offline. */
    public function choose(User $user, int $campusId, string $device, string $name, bool $replace): OfflineCounter
    {
        return DB::transaction(function () use ($user, $campusId, $device, $name, $replace) {
            // Locked, so two computers cannot both be chosen.
            DB::table('campuses')->where('id', $campusId)->lockForUpdate()->first();
            $current = OfflineCounter::active()->where('campus_id', $campusId)->where('device', '!=', $device)->first();

            if ($current && !$replace) {
                throw ValidationException::withMessages(['replace' => "{$current->name} already takes fees offline for this campus. It last had contact on "
                    . ($current->last_seen_at ?? $current->created_at)->format('d M Y, H:i') . '.']);
            }
            $current?->update(['stopped_at' => now()]);

            return OfflineCounter::updateOrCreate(['campus_id' => $campusId, 'device' => $device],
                ['institution_id' => $user->institution_id, 'name' => $name, 'chosen_by' => $user->id, 'last_seen_at' => now(), 'stopped_at' => null]);
        });
    }

    /**
     * @param array{uuid: string, number: int, invoice_ids: int[], amount: float, method: string, reference: ?string, book_number: ?int, taken_at: string, student: string, bills: string[], cancelled: ?string} $data
     */
    public function receive(OfflineCounter $counter, ?Student $student, array $data, User $cashier): OfflinePayment
    {
        return DB::transaction(function () use ($counter, $student, $data, $cashier) {
            // Locked, so a computer that sends the same payment twice at once is answered in turn.
            OfflineCounter::whereKey($counter->id)->lockForUpdate()->first();
            if ($known = OfflinePayment::where('uuid', $data['uuid'])->first()) {
                return $known;
            }

            // A computer whose clock runs ahead cannot put money in the future.
            $day     = Carbon::parse($data['taken_at'])->startOfDay()->min(today());
            $payment = new OfflinePayment([
                'uuid' => $data['uuid'], 'institution_id' => $counter->institution_id, 'number' => $data['number'],
                'student_id' => $student?->id, 'taken_by' => $cashier->id, 'taken_on' => $day, 'amount' => $data['amount'], 'method' => $data['method'],
                'details' => collect($data)->only(['invoice_ids', 'reference', 'book_number', 'taken_at', 'student', 'bills'])->all(),
                'status' => 'review',
            ]);
            $payment->counter()->associate($counter);

            if ($counter->payments()->where('number', $data['number'])->exists()) {
                // Only if the computer's memory was put back to an older copy.
                $payment->number  = $counter->payments()->max('number') + 1;
                $payment->problem = "The paper given to the family says {$counter->receiptNumber($data['number'])}, which another payment has too.";
            }

            if ($data['cancelled'] ?? null) {
                $payment->fill(['status' => 'cancelled', 'note' => $data['cancelled'], 'handled_by' => $cashier->id, 'handled_at' => now()])->save();
            } elseif (!$student) {
                $payment->fill(['problem' => 'The student is no longer on the site.'])->save();
            } else {
                $this->record($payment, $student, $data['invoice_ids'], $cashier, $data['book_number'] ?? null);
            }

            return $payment;
        });
    }

    /** Puts a payment that needed a look on the student's oldest unpaid vouchers. */
    public function apply(OfflinePayment $payment, User $by): void
    {
        DB::transaction(function () use ($payment, $by) {
            $payment = OfflinePayment::whereKey($payment->id)->lockForUpdate()->first();
            if ($payment->status !== 'review' || !$payment->student) {
                throw ValidationException::withMessages(['payment' => 'This payment was already dealt with.']);
            }

            $ids = [];
            $due = 0;
            foreach (self::unpaid($payment->student) as $invoice) {
                if (round($due, 2) >= $payment->amount) {
                    break;
                }
                $ids[] = $invoice->id;
                $due  += $invoice->dueOn($payment->taken_on);
            }
            if (round($due, 2) < $payment->amount) {
                throw ValidationException::withMessages(['payment' => "{$payment->student->name} owes only {$payment->student->institution->formatMoney($due)} now. Give the money back, or wait for the next voucher."]);
            }

            // Someone looked and wants it counted, so a reference that another payment has too is told apart by the receipt number.
            $reference = $payment->details['reference'] ?? null;
            if ($reference && Payment::where('transaction_id', $reference)->exists()) {
                $payment->details = ['reference' => "{$reference} {$payment->receipt_number}"] + $payment->details;
            }
            $payment->problem = null;
            $this->record($payment, $payment->student, $ids, $payment->taker ?? $by, $payment->details['book_number'] ?? null);
            if ($payment->status === 'review') {
                throw ValidationException::withMessages(['payment' => $payment->problem]);
            }
            $payment->update(['handled_by' => $by->id, 'handled_at' => $payment->problem ? null : now()]);
        });
    }

    /** @return Collection<int, Invoice> oldest first */
    private static function unpaid(Student $student): Collection
    {
        return Invoice::inPayingOrder($student->invoices()->unpaid()->withPaid()->with('institution')->get());
    }

    private function record(OfflinePayment $payment, Student $student, array $invoiceIds, User $cashier, ?int $bookNumber): void
    {
        $save = fn (?int $book) => $this->payments->record($student, $invoiceIds, $payment->amount, $payment->method,
            // The number on the paper the family holds, so the payment can be found by it.
            $payment->details['reference'] ?? $payment->receipt_number, $payment->taken_on, $cashier, bookNumber: $book);

        try {
            try {
                $made = $save($bookNumber);
            } catch (ValidationException $e) {
                if (!$bookNumber || !array_key_exists("book_numbers.{$student->id}", $e->errors())) {
                    throw $e;
                }
                // The money matters more than the number, which the office can correct later.
                $made             = $save(null);
                $payment->problem = trim("{$payment->problem} Book receipt {$bookNumber} was already used, so the payment has no book number.");
            }
            $payment->fill(['status' => 'recorded', 'group_id' => $made->first()?->group_id]);
        } catch (ValidationException $e) {
            $payment->problem = trim("{$payment->problem} {$e->getMessage()}");
        }
        $payment->save();
    }

    public static function ofReceipt(Payment $payment): ?OfflinePayment
    {
        return $payment->group_id ? OfflinePayment::where('group_id', $payment->group_id)->with('counter')->first() : null;
    }
}
