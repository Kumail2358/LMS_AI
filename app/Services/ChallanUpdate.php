<?php

namespace App\Services;

use App\Models\ClassFee;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Brings a student's monthly challans in line with their fee arrangement and scholarships, as long as nothing has been paid on them. */
class ChallanUpdate
{
    /**
     * @param bool $fees whether optional fees are added and dropped too, or only the discounts change
     * @return int how many challans changed
     */
    public function apply(Student $student, CarbonInterface $from, bool $fees): int
    {
        $student->load(['optionalFees', 'scholarships']);
        $optional = $fees ? FeeType::where('institution_id', $student->institution_id)->where('is_mandatory', false)->pluck('id') : collect();

        return DB::transaction(function () use ($student, $from, $fees, $optional) {
            // Locked, so a payment being recorded at the same moment is not overwritten.
            $challans = $student->invoices()->whereDate('billing_month', '>=', $from->copy()->startOfMonth())
                // One that a scholarship covers in full is "paid" without any payment.
                ->whereIn('status', [...Invoice::UNPAID, 'paid'])->whereDoesntHave('payments')
                ->lockForUpdate()->with('items')->get()
                // Asked again now that they are locked: a payment may have come in while waiting.
                ->reject(fn (Invoice $challan) => $challan->payments()->lockForUpdate()->exists());

            return $challans->filter(function (Invoice $challan) use ($student, $fees, $optional) {
                $changed = $fees && $this->updateFees($challan, $student, $optional);

                return $this->updateDiscounts($challan, $student) || $changed;
            })->count();
        });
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
        $lines    = $student->discountsOn((float) $challan->amount, $challan->billing_month);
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
