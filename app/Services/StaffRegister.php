<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\LeaveRequest;
use App\Models\StaffAttendance;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Staff attendance, together with approved leave. */
class StaffRegister
{
    /** Staff to show for some days: those working now, and any marked on those days who left since. */
    public function staff(User $manager, Carbon $from, Carbon $to): Collection
    {
        return User::forStaff($manager)->staff()
            ->where(fn ($q) => $q->where('is_active', true)
                ->orWhereIn('id', StaffAttendance::whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->select('user_id')))
            ->with(['role', 'campus'])->orderBy('name')->get();
    }

    /**
     * What each person did each day. Being marked present beats leave, because they came in after all.
     * Leave beats absent, because sick leave is often approved afterwards. Unmarked days are left out.
     *
     * @param int[] $userIds
     * @return Collection<int, Collection<string, array{status: string, record: ?StaffAttendance, leave: ?LeaveRequest}>> by user id, then date
     */
    public function days(Institution $school, array $userIds, Carbon $from, Carbon $to): Collection
    {
        $records = StaffAttendance::whereIn('user_id', $userIds)->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->get()->groupBy('user_id');
        $leaves  = LeaveRequest::whereIn('user_id', $userIds)->where('status', 'approved')->between($from, $to)->with('type')->get()->groupBy('user_id');
        $working = $leaves->isEmpty() ? [] : $school->workingDays($from, $to);

        return collect($userIds)->mapWithKeys(function (int $userId) use ($records, $leaves, $working) {
            $days = ($records[$userId] ?? collect())->mapWithKeys(fn (StaffAttendance $record) => [
                $record->date->toDateString() => ['status' => $record->status, 'record' => $record, 'leave' => null],
            ])->all();

            foreach ($leaves[$userId] ?? [] as $leave) {
                foreach ($working as $date) {
                    if ($date < $leave->from_date->toDateString() || $date > $leave->to_date->toDateString()) {
                        continue;
                    }
                    $day    = $days[$date] ?? ['status' => 'leave', 'record' => null];
                    $status = match (true) {
                        $leave->is_half_day         => $day['record'] ? $day['status'] : null,
                        $day['status'] === 'absent' => 'leave',
                        default                     => $day['status'],
                    };
                    // Half a day off says nothing about the other half, so an unmarked day stays unmarked.
                    $days[$date] = ['status' => $status, 'leave' => $leave] + $day;
                }
            }
            ksort($days);

            return [$userId => collect($days)];
        });
    }

    /**
     * @param array<int, array{status: string, arrived_at?: ?string, left_at?: ?string, remarks?: ?string}> $rows by user id
     */
    public function save(User $manager, Carbon $date, array $rows): void
    {
        DB::transaction(function () use ($manager, $date, $rows) {
            $staff    = $this->staff($manager, $date, $date)->keyBy('id');
            $existing = StaffAttendance::whereIn('user_id', $staff->keys())->whereDate('date', $date)->get()->keyBy('user_id');

            foreach (array_intersect_key($rows, $staff->all()) as $userId => $row) {
                // "On leave" means there is nothing to record: the leave request already says it.
                if ($row['status'] === 'leave') {
                    ($existing[$userId] ?? null)?->delete();
                    continue;
                }
                $record = $existing[$userId] ?? new StaffAttendance(['user_id' => $userId, 'date' => $date]);
                $times  = $row['status'] === 'absent' ? ['arrived_at' => null, 'left_at' => null] : ['arrived_at' => $row['arrived_at'] ?? null, 'left_at' => $row['left_at'] ?? null];
                $record->fill([
                    'status'      => $this->statusFor($manager->institution, $row['status'], $times['arrived_at']),
                    'remarks'     => $row['remarks'] ?? null,
                    'recorded_by' => $manager->id,
                ] + $times)->save();
            }
        });
    }

    /** With an arrival time and a start time, the clock decides between present and late. */
    private function statusFor(Institution $school, string $status, ?string $arrivedAt): string
    {
        if (!$arrivedAt || !$school->staff_starts_at || !in_array($status, ['present', 'late'], true)) {
            return $status;
        }

        return $arrivedAt > Carbon::parse($school->staff_starts_at)->addMinutes($school->staff_grace_minutes)->format('H:i') ? 'late' : 'present';
    }
}
