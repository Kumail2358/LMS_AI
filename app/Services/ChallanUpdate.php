<?php

namespace App\Services;

use App\Models\ClassFee;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Brings a student's bills in line with their fee arrangement and scholarships, as long as nothing has been paid on them. */
class ChallanUpdate
{
    /**
     * @param bool $fees whether optional fees are added and dropped too, or only the discounts change
     * @return int how many bills changed
     */
    public function apply(Student $student, CarbonInterface $from, bool $fees): int
    {
        $student->load(['optionalFees', 'scholarships']);
        $optional = $fees ? FeeType::where('institution_id', $student->institution_id)->where('is_mandatory', false)->pluck('id') : collect();

        return DB::transaction(function () use ($student, $from, $fees, $optional) {
            // Locked, so a payment being recorded at the same moment is not overwritten.
            $challans = $student->invoices()->where(fn ($q) => $q->whereDate('billing_month', '>=', $from->copy()->startOfMonth())
                    ->orWhere(fn ($q) => $q->whereNull('billing_month')->whereDate('due_date', '>=', $from->copy()->startOfMonth())))
                // One that a scholarship covers in full is "paid" without any payment.
                ->where(fn ($q) => $q->whereIn('status', Invoice::UNPAID)->orWhere(fn ($q) => $q->where('status', 'paid')->where('net_amount', 0)))
                ->whereDoesntHave('payments')->orderBy('id')
                ->lockForUpdate()->with(['items', 'feeType'])->get()
                ->filter(fn (Invoice $challan) => $this->follows($challan))
                // Asked again now that they are locked: a payment may have come in while waiting.
                ->reject(fn (Invoice $challan) => $challan->payments()->lockForUpdate()->exists());

            return $challans->filter(function (Invoice $challan) use ($student, $fees, $optional) {
                $changed = $fees && $challan->billing_month && $this->updateFees($challan, $student, $optional);

                return $this->updateDiscounts($challan, $student) || $changed;
            })->count();
        });
    }

    /** Says which of the student's unpaid bills were not touched, and why, so nobody is left guessing. */
    public function leftAlone(Student $student, CarbonInterface $from): string
    {
        $unpaid = $student->invoices()->unpaid()->with(['feeType', 'payments'])->get();
        [$started, $rest] = $unpaid->partition(fn (Invoice $bill) => $bill->payments->isNotEmpty());
        [$fixed, $rest]   = $rest->partition(fn (Invoice $bill) => !$this->follows($bill));
        $older = $rest->filter(fn (Invoice $bill) => $bill->month()->lt($from->copy()->startOfMonth()));

        return ($started->isNotEmpty() ? " {$started->count()} unpaid bill(s) already had a payment, so they stay the same." : '')
            . ($fixed->isNotEmpty() ? " {$fixed->count()} unpaid bill(s) are for a one time fee or were made without discounts, so they stay the same." : '')
            . ($older->isNotEmpty() ? " {$older->count()} unpaid bill(s) are for months before {$from->format('F Y')}. Pick an earlier month to change them too." : '');
    }

    /**
     * A bill made by hand follows the arrangement unless the office unticked that, which leaves an empty
     * list, or it is for a one time fee such as admission.
     */
    private function follows(Invoice $challan): bool
    {
        return $challan->billing_month || ($challan->discount_lines !== [] && ($challan->discount_lines || $challan->feeType?->frequency !== 'once'));
    }

    /** Fees already on the challan keep their price. */
    private function updateFees(Invoice $challan, Student $student, $optional): bool
    {
        $chosen  = $student->optionalFees;
        $dropped = $challan->items->filter(fn ($item) => $optional->contains($item->fee_type_id) && !$chosen->contains($item->fee_type_id));
        // A yearly fee belongs on one challan only, so just the monthly ones are added.
        $missing = $chosen->where('frequency', 'monthly')->whereNotIn('id', $challan->items->pluck('fee_type_id'));
        $prices  = ClassFee::where('campus_id', $challan->campus_id)->where('grade_level_id', $student->grade_level_id)
            ->whereIn('fee_type_id', $missing->pluck('id'))->where('amount', '>', 0)->with('feeType')->get();

        if ($dropped->isEmpty() && $prices->isEmpty()) {
            return false;
        }

        $challan->items()->whereKey($dropped->pluck('id'))->delete();
        foreach ($prices as $price) {
            $challan->items()->create(['fee_type_id' => $price->fee_type_id, 'name' => $price->feeType->name, 'amount' => $price->amount]);
        }
        $challan->amount = round($challan->items()->sum('amount'), 2);

        return true;
    }

    private function updateDiscounts(Invoice $challan, Student $student): bool
    {
        $others   = $student->invoices()->whereKeyNot($challan->id)->whereNotNull('discount_lines')->get()
            ->filter(fn (Invoice $other) => $other->month()->isSameMonth($challan->month()));
        $lines    = $student->discountsOn((float) $challan->amount, $challan->tuition(), $challan->month(), Invoice::takenBy($others), $challan->typedDiscount());
        $discount = round(array_sum(array_column($lines, 'amount')), 2);
        $before   = [(float) $challan->getOriginal('amount'), (float) $challan->discount, array_column($challan->discount_lines ?? [], 'name')];

        // Nothing left to pay means nothing to be late with.
        $bill = round((float) $challan->amount - $discount + (float) $challan->fine, 2);
        $challan->late_fine = $bill > 0 ? $challan->late_fine : 0;
        $challan->fill([
            'discount'       => $discount,
            'discount_lines' => $lines ?: null,
            'net_amount'     => round($bill + (float) $challan->late_fine, 2),
            'status'         => $bill > 0 ? 'pending' : 'paid',
        ])->save();

        return $before !== [(float) $challan->amount, $discount, array_column($lines, 'name')];
    }
}
