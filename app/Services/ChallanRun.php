<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Campus;
use App\Models\ClassFee;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Bills every active student of a campus for one month. */
class ChallanRun
{
    /**
     * Safe to repeat: students who already have a challan for the month are skipped.
     *
     * @param int[] $feeTypeIds
     * @param int[] $gradeLevelIds
     * @return array{created: int, skipped: int, unpriced: int, classless: int}
     */
    public function create(Campus $campus, Carbon $month, Carbon $dueDate, array $feeTypeIds, array $gradeLevelIds): array
    {
        $month  = $month->copy()->startOfMonth();
        $prices = ClassFee::where('campus_id', $campus->id)->whereIn('fee_type_id', $feeTypeIds)->where('amount', '>', 0)
            ->with('feeType')->orderBy('fee_type_id')->get()->groupBy('grade_level_id');
        $year   = AcademicYear::where('institution_id', $campus->institution_id)
            ->whereDate('start_date', '<=', $month->copy()->endOfMonth())->whereDate('end_date', '>=', $month)->orderByDesc('start_date')->first();
        $result = ['created' => 0, 'skipped' => 0, 'unpriced' => 0,
            'classless' => Student::where('campus_id', $campus->id)->where('status', 'active')->whereNull('grade_level_id')->count()];

        DB::transaction(function () use ($campus, $month, $dueDate, $gradeLevelIds, $prices, $year, &$result) {
            $billed = Invoice::whereDate('billing_month', $month)->where('institution_id', $campus->institution_id)->pluck('student_id')->flip();
            // Bills made by hand for the month may have used a fixed scholarship already.
            $byHand = Invoice::whereNull('billing_month')->where('institution_id', $campus->institution_id)->whereNotNull('discount_lines')
                ->whereDate('due_date', '>=', $month)->whereDate('due_date', '<=', $month->copy()->endOfMonth())->get()->groupBy('student_id');

            Student::where('campus_id', $campus->id)->where('status', 'active')->whereIn('grade_level_id', $gradeLevelIds)
                ->with(['optionalFees', 'scholarships'])
                ->chunkById(200, function ($students) use ($campus, $month, $dueDate, $prices, $year, $billed, $byHand, &$result) {
                    $items = [];

                    foreach ($students as $student) {
                        $fees = $prices->get($student->grade_level_id, collect())
                            ->filter(fn (ClassFee $fee) => $fee->feeType->is_mandatory || $student->optionalFees->contains($fee->fee_type_id));

                        if ($billed->has($student->id)) {
                            $result['skipped']++;
                            continue;
                        }
                        if ($fees->isEmpty()) {
                            $result['unpriced']++;
                            continue;
                        }

                        $amount   = round($fees->sum('amount'), 2);
                        $lines    = $student->discountsOn($this->onBill($fees), $month, Invoice::takenBy($byHand->get($student->id, collect())));
                        $discount = round(array_sum(array_column($lines, 'amount')), 2);

                        $invoice = Invoice::create([
                            'institution_id'   => $campus->institution_id,
                            'campus_id'        => $campus->id,
                            'student_id'       => $student->id,
                            'academic_year_id' => $year?->id,
                            'billing_month'    => $month,
                            'amount'           => $amount,
                            'discount'         => $discount,
                            'discount_lines'   => $lines ?: null,
                            'net_amount'       => round($amount - $discount, 2),
                            'due_date'         => $dueDate,
                            // A full scholarship leaves nothing to collect.
                            'status'           => $amount > $discount ? 'pending' : 'paid',
                        ]);

                        foreach ($fees as $fee) {
                            $items[] = ['invoice_id' => $invoice->id, 'fee_type_id' => $fee->fee_type_id, 'name' => $fee->feeType->name, 'amount' => $fee->amount];
                        }
                        $result['created']++;
                    }

                    InvoiceItem::insert($items);
                });
        });

        return $result;
    }

    /** @param Collection<int, ClassFee> $fees */
    private function onBill(Collection $fees): array
    {
        return $fees->map(fn (ClassFee $fee) => ['id' => $fee->fee_type_id, 'tuition' => $fee->feeType->is_tuition, 'amount' => $fee->amount])->values()->all();
    }

    /** @return Collection<int, ClassFee> the monthly fees of every class of these campuses */
    public function monthlyPrices(array $campusIds): Collection
    {
        return ClassFee::whereIn('campus_id', $campusIds)->where('amount', '>', 0)
            ->whereHas('feeType', fn ($q) => $q->where('frequency', 'monthly'))->with('feeType')->orderBy('fee_type_id')->get();
    }

    /**
     * What a challan of the monthly fees would be for one student, to show before it is made.
     *
     * @param ?Collection<int, ClassFee> $prices from monthlyPrices(), so a list of students does not read them for each one
     * @return array{fees: Collection, discounts: array, net: float}
     */
    public function preview(Student $student, Carbon $month, ?Collection $prices = null): array
    {
        $fees = ($prices ?? $this->monthlyPrices([$student->campus_id]))
            ->where('campus_id', $student->campus_id)->where('grade_level_id', $student->grade_level_id)
            ->filter(fn (ClassFee $fee) => $fee->feeType->is_mandatory || $student->optionalFees->contains($fee->fee_type_id));
        $amount    = round($fees->sum('amount'), 2);
        $discounts = $student->discountsOn($this->onBill($fees), $month);

        return ['fees' => $fees, 'discounts' => $discounts, 'net' => round($amount - array_sum(array_column($discounts, 'amount')), 2)];
    }
}
