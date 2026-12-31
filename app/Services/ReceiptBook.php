<?php

namespace App\Services;

use App\Models\BookReceipt;
use App\Models\Payment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Keeps the numbers of the paper receipt book beside the payments, and never the same number twice in a campus. */
class ReceiptBook
{
    /** The number after the last one entered. Null until the campus has entered its first. */
    public function next(int $campusId): ?int
    {
        // The last one entered, not the highest, so one mistyped number does not spoil every suggestion after it.
        $last = BookReceipt::where('campus_id', $campusId)->latest('id')->value('number');
        if ($last === null) {
            return null;
        }

        do {
            $last++;
        } while (BookReceipt::where('campus_id', $campusId)->where('number', $last)->exists());

        return $last;
    }

    /**
     * Puts the payments of one receipt under a number of the book. An empty number takes them out of it.
     *
     * @param Collection<int, Payment> $payments
     * @param string $field the form field that an error belongs to
     */
    public function assign(Collection $payments, int $campusId, ?int $number, string $field): void
    {
        DB::transaction(function () use ($payments, $campusId, $number, $field) {
            $receipt = $payments->first()->bookReceipt;
            // Books brought in from Excel can have one number on two receipts. Changing one leaves the other as it is.
            $shared = $receipt?->payments()->whereKeyNot($payments->modelKeys())->exists();

            if ($number === null) {
                $shared ? Payment::whereKey($payments->modelKeys())->update(['book_receipt_id' => null]) : $receipt?->delete();

                return;
            }
            if ($receipt?->number === $number) {
                return;
            }
            if (BookReceipt::where('campus_id', $campusId)->where('number', $number)->exists()) {
                $this->refuse($field, $number, $campusId);
            }

            try {
                if ($receipt && !$shared) {
                    $receipt->update(['number' => $number]);
                } else {
                    $receipt = BookReceipt::create(['campus_id' => $campusId, 'number' => $number]);
                    Payment::whereKey($payments->pluck('id'))->update(['book_receipt_id' => $receipt->id]);
                }
            } catch (UniqueConstraintViolationException) {
                // Another cashier saved the same number a moment ago.
                $this->refuse($field, $number, $campusId);
            }
        });
    }

    private function refuse(string $field, int $number, int $campusId): never
    {
        throw ValidationException::withMessages([$field => "Book receipt {$number} is already used. The next free number is {$this->next($campusId)}."]);
    }
}
