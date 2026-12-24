<?php

namespace App\Services;

use App\Models\AttendanceDevice;
use App\Models\StaffScan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Turns scans from attendance devices into the staff register. */
class StaffScans
{
    public function __construct(private readonly StaffRegister $register)
    {
    }

    /**
     * Safe to repeat: devices send the same scans again when they missed the answer.
     *
     * @param array<int, array{number: string, at: Carbon}> $scans
     */
    public function receive(AttendanceDevice $device, array $scans): void
    {
        // A new device sends its whole history. Days before it was added are settled, and may have been paid for.
        $scans  = array_filter($scans, fn (array $scan) => $scan['at']->gte($device->created_at->copy()->startOfDay()));
        $future = array_filter($scans, fn (array $scan) => $scan['at']->gt(now()->addMinutes(10)));
        $scans  = array_diff_key($scans, $future);

        DB::transaction(function () use ($device, $scans) {
            // One batch at a time, so two devices that report the same person do not undo each other.
            $device->institution()->lockForUpdate()->first();
            $people = User::where('institution_id', $device->institution_id)->whereIn('device_number', array_column($scans, 'number'))->pluck('id', 'device_number');

            $new = collect($scans)->map(fn (array $scan) => StaffScan::firstOrCreate(
                ['attendance_device_id' => $device->id, 'number' => $scan['number'], 'scanned_at' => $scan['at']],
                ['user_id' => $people[$scan['number']] ?? null],
            ))->filter->wasRecentlyCreated;

            $this->register($new);
        });

        if ($future) {
            $device->update(['problem' => 'Its clock is wrong. It sent a scan for ' . reset($future)['at']->format('d M Y, H:i') . ', which was ignored.']);
        } elseif ($scans && $device->problem) {
            $device->update(['problem' => null]);
        }
    }

    /** Give someone a device number, along with the scans it made before anyone had it. */
    public function assign(User $person, ?string $number): void
    {
        DB::transaction(function () use ($person, $number) {
            $person->institution()->lockForUpdate()->first();
            $person->forceFill(['device_number' => $number])->save();
            if ($number === null) {
                return;
            }

            $scans = StaffScan::whereNull('user_id')->where('number', $number)
                ->whereHas('device', fn ($q) => $q->where('institution_id', $person->institution_id))->get();
            StaffScan::whereKey($scans->modelKeys())->update(['user_id' => $person->id]);
            $this->register($scans->each(fn (StaffScan $scan) => $scan->user_id = $person->id));
        });
    }

    /** @param Collection<int, StaffScan> $new */
    private function register(Collection $new): void
    {
        foreach ($new->whereNotNull('user_id')->groupBy(fn (StaffScan $scan) => $scan->user_id . ' ' . $scan->scanned_at->toDateString()) as $scans) {
            $this->register->applyScans(User::find($scans->first()->user_id), $scans->first()->scanned_at->copy()->startOfDay(), $scans->pluck('id')->all());
        }
    }
}
