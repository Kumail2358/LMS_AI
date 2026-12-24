<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceDevice;
use App\Models\StaffScan;
use App\Models\User;
use App\Services\StaffScans;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Attendance devices, and which device number belongs to whom. */
class StaffDeviceController extends Controller
{
    public function index()
    {
        $devices = AttendanceDevice::forStaff(Auth::user())->with('campus')->orderBy('id')->get();

        return view('staff.devices', [
            'devices'  => $devices,
            'campuses' => $this->campuses(),
            'staff'    => $this->staff()->with('role')->orderBy('name')->get(),
            'unknown'  => StaffScan::whereNull('user_id')->whereIn('attendance_device_id', $devices->modelKeys())
                ->selectRaw('number, count(*) as scans, max(scanned_at) as last_scan')->groupBy('number')->orderByDesc('last_scan')->limit(50)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'      => 'required|string|max:50',
            'serial'    => 'required|alpha_num:ascii|max:50|unique:attendance_devices',
            'campus_id' => ['required', Rule::in($this->campuses()->modelKeys())],
        ], ['serial.unique' => 'This device was already added.']);
        AttendanceDevice::create($data + ['institution_id' => Auth::user()->institution_id]);

        return back()->with('success', 'Device added. It shows as connected after its first call.');
    }

    public function destroy(AttendanceDevice $device)
    {
        abort_unless($device->isInScopeOf(Auth::user()), 403);
        $device->delete();

        return back()->with('success', 'Device removed. Attendance it already recorded is kept.');
    }

    public function saveNumbers(Request $request, StaffScans $scans)
    {
        $data    = $request->validateWithBag('numbers', ['numbers' => 'required|array', 'numbers.*' => 'nullable|alpha_num:ascii|max:24'],
            ['numbers.*.alpha_num' => 'Device numbers have only digits and letters.']);
        $numbers = array_map(fn (?string $number) => $number === null ? null : StaffScan::normalise($number), $data['numbers']);
        $staff   = $this->staff()->get()->keyBy('id');
        $numbers = array_intersect_key($numbers, $staff->all());

        // Someone at another campus, or who has left, may hold the number too.
        $taken = User::where('institution_id', Auth::user()->institution_id)->whereNotNull('device_number')->whereNotIn('id', array_keys($numbers))->pluck('name', 'device_number');
        $used  = [];
        foreach (array_filter($numbers, fn ($number) => $number !== null) as $id => $number) {
            if ($holder = $used[$number] ?? $taken[$number] ?? null) {
                throw ValidationException::withMessages(['numbers' => "{$holder} and {$staff[$id]->name} cannot both have number {$number}."])->errorBag('numbers');
            }
            $used[$number] = $staff[$id]->name;
        }

        $changed = array_filter($numbers, fn ($number, $id) => $staff[$id]->device_number !== $number, ARRAY_FILTER_USE_BOTH);
        // Emptied first, so two people can swap numbers.
        User::whereKey(array_keys($changed))->update(['device_number' => null]);
        foreach ($changed as $id => $number) {
            $scans->assign($staff[$id], $number);
        }

        return back()->with('success', 'Device numbers saved.');
    }

    private function staff()
    {
        return User::forStaff(Auth::user())->staff()->where('is_active', true);
    }
}
