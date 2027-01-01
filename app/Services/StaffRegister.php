<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\LeaveRequest;
use App\Models\StaffAttendance;
use App\Models\StaffScan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Staff attendance, together with approved leave. */
class StaffRegister
{
    public function __construct(private readonly StaffLeave $leave)
    {
    }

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
     * @param array<int, array{status: string, leave_type_id?: ?int, arrived_at?: ?string, left_at?: ?string, remarks?: ?string}> $rows by user id
     */
    public function save(User $manager, Carbon $date, array $rows): void
    {
        DB::transaction(function () use ($manager, $date, $rows) {
            $staff    = $this->staff($manager, $date, $date)->keyBy('id');
            $existing = StaffAttendance::whereIn('user_id', $staff->keys())->whereDate('date', $date)->get()->keyBy('user_id');

            $onLeave  = LeaveRequest::whereIn('user_id', $staff->keys())->where(['status' => 'approved', 'is_half_day' => false])->between($date, $date)->pluck('user_id');

            foreach (array_intersect_key($rows, $staff->all()) as $userId => $row) {
                // "On leave" is not recorded here: the leave request says it.
                if ($row['status'] === 'leave') {
                    if (!$onLeave->contains($userId)) {
                        $this->recordLeave($manager, $staff[$userId], $date, $row);
                    }
                    ($existing[$userId] ?? null)?->delete();
                    continue;
                }
                $record = $existing[$userId] ?? new StaffAttendance(['user_id' => $userId, 'date' => $date]);
                $times  = $row['status'] === 'absent' ? ['arrived_at' => null, 'left_at' => null] : ['arrived_at' => $row['arrived_at'] ?? null, 'left_at' => $row['left_at'] ?? null];
                $record->fill([
                    'status'  => $this->statusFor($manager->institution, $row['status'], $times['arrived_at']),
                    'remarks' => $row['remarks'] ?? null,
                ] + $times);
                // The page saves everyone at once. A row nobody touched stays as the device or a colleague left it.
                if ($record->isDirty()) {
                    $record->fill(['recorded_by' => $manager->id])->save();
                }
            }
        });
    }

    /** Whether a manager can put someone on leave from the register, for a day without any leave yet. */
    public function canRecordLeave(User $manager, User $person, Carbon $date): bool
    {
        return $person->is_active && $this->leave->mayDecide($manager, $person)
            && $date->gte(today()->subDays(StaffLeave::DAYS_BACK));
    }

    /** One day of leave agreed with the office, so that balances and pay are right. */
    private function recordLeave(User $manager, User $person, Carbon $date, array $row): void
    {
        $refuse = fn (string $why) => throw ValidationException::withMessages(["staff.{$person->id}.leave_type_id" => "{$person->name}: {$why}"]);

        if (!$this->canRecordLeave($manager, $person, $date)) {
            $refuse('you cannot record leave for this person on this day.');
        }
        if (empty($row['leave_type_id'])) {
            $refuse('choose the kind of leave.');
        }
        try {
            $day = $date->toDateString();
            $this->leave->request($person, ['leave_type_id' => $row['leave_type_id'], 'from_date' => $day, 'to_date' => $day, 'reason' => $row['remarks'] ?? null], $manager);
        } catch (ValidationException $problem) {
            $refuse(lcfirst($problem->getMessage()));
        }
    }

    /**
     * Fill in a day from the person's scans: the first is when they arrived, the last is when they left.
     * Which button they pressed is ignored, because people forget. What the office typed stays.
     *
     * @param int[] $newScanIds scans that were not counted before
     */
    public function applyScans(User $person, Carbon $date, array $newScanIds): void
    {
        $scans  = StaffScan::where('user_id', $person->id)->whereDate('scanned_at', $date)->orderBy('scanned_at')->get();
        $before = $this->scanTimes($scans->except($newScanIds));
        $now    = $this->scanTimes($scans);
        $record = StaffAttendance::where('user_id', $person->id)->whereDate('date', $date)->first()
            ?? new StaffAttendance(['user_id' => $person->id, 'date' => $date, 'status' => 'present']);

        if ($record->status === 'absent') {
            // Marked absent in the morning, then came in. A mark made after the scan is a decision, and stays.
            if ($scans->last()->scanned_at->lte($record->updated_at)) {
                return;
            }
            $record->status = 'present';
        }

        foreach ($now as $field => $time) {
            // A time that differs from what the scans gave before was typed by the office.
            if ($record->$field === null || $record->$field === $before[$field]) {
                $record->$field = $time;
            }
        }
        if ($record->isDirty('arrived_at') || !$record->exists) {
            $record->status = $this->statusFor($person->institution, $record->status, $record->arrived_at);
        }
        $record->save();
    }

    /** @return array{arrived_at: ?string, left_at: ?string} */
    private function scanTimes(Collection $scans): array
    {
        [$first, $last] = [$scans->first()?->scanned_at, $scans->last()?->scanned_at];

        // Scanning twice at the door in the morning is not leaving.
        return ['arrived_at' => $first?->format('H:i'), 'left_at' => $first && $first->diffInMinutes($last) >= 30 ? $last->format('H:i') : null];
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
