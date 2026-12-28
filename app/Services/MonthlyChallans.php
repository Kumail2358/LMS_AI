<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Institution;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Makes each month's challans for the schools that asked for it, from their monthly fees and class fees. */
class MonthlyChallans
{
    public function __construct(private ChallanRun $run) {}

    /** Returns how many challans were made. Months missed while the scheduler was down are made up. */
    public function createDue(): int
    {
        $created = 0;

        foreach (Institution::whereDate('next_challans_on', '<=', today())->pluck('id') as $id) {
            try {
                $created += $this->forSchool($id);
            } catch (Throwable $problem) {
                // One school's problem must not stop the others. Its date has not moved, so it is tried again tomorrow.
                report($problem);
            }
        }

        return $created;
    }

    private function forSchool(int $id): int
    {
        return DB::transaction(function () use ($id) {
            $school  = Institution::whereKey($id)->lockForUpdate()->first();
            $fees    = FeeType::where('institution_id', $id)->where('frequency', 'monthly')->pluck('id')->all();
            $grades  = GradeLevel::where('institution_id', $id)->pluck('id')->all();
            $created = 0;

            while ($school->next_challans_on?->lte(today())) {
                foreach (Campus::where('institution_id', $id)->get() as $campus) {
                    $created += $this->run->create($campus, $school->next_challans_on, today()->addDays($school->challan_due_days), $fees, $grades)['created'];
                }
                $school->next_challans_on = $school->next_challans_on->copy()->addMonthNoOverflow();
            }
            $school->save();

            return $created;
        });
    }

    /** The next time this day of the month comes round, never today: tonight's run has already passed. */
    public static function nextDate(int $day): Carbon
    {
        $date = today()->setDay($day);

        return $date->isFuture() ? $date : $date->addMonthNoOverflow();
    }
}
