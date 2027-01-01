<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LeaveType;
use App\Models\StaffAttendance;
use App\Models\StaffScan;
use App\Models\User;
use App\Services\StaffRegister;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StaffAttendanceController extends Controller
{
    public function __construct(private readonly StaffRegister $register)
    {
    }

    public function index(Request $request)
    {
        $request->validate(['date' => 'nullable|date|before_or_equal:today']);
        $date   = ($request->date('date') ?? today())->startOfDay();
        $school = Auth::user()->institution;
        $staff  = $this->register->staff(Auth::user(), $date, $date);
        $isOpen = (bool) $school->workingDays($date, $date);

        return view('staff.attendance', [
            'date'   => $date,
            'school' => $school,
            'staff'  => $staff,
            'days'   => $this->register->days($school, $staff->modelKeys(), $date, $date)->map(fn ($days) => $days->first()),
            'scans'  => StaffScan::whereIn('user_id', $staff->modelKeys())->whereDate('scanned_at', $date)->orderBy('scanned_at')->get()->groupBy('user_id'),
            'leaveTypes' => LeaveType::where('institution_id', $school->id)->orderBy('id')->pluck('name', 'id'),
            'canRecordLeave' => $staff->mapWithKeys(fn (User $person) => [$person->id => $isOpen && $this->register->canRecordLeave(Auth::user(), $person, $date)]),
            'isOpen' => $isOpen,
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'date'               => 'required|date|before_or_equal:today',
            'staff'              => 'required|array',
            'staff.*.status'     => ['required', Rule::in([...array_keys(StaffAttendance::STATUSES), 'leave'])],
            'staff.*.leave_type_id' => ['nullable', Rule::exists('leave_types', 'id')->where('institution_id', Auth::user()->institution_id)],
            'staff.*.arrived_at' => 'nullable|date_format:H:i',
            'staff.*.left_at'    => ['nullable', 'date_format:H:i', 'after:staff.*.arrived_at'],
            'staff.*.remarks'    => 'nullable|string|max:255',
        ], [
            'staff.required'              => 'There is no one to mark.',
            'staff.*.left_at.after'       => 'The leaving time must be after the arrival time.',
            'staff.*.*.date_format'       => 'Write times like 08:15.',
        ]);

        $date = Carbon::parse($data['date'])->startOfDay();
        $this->register->save(Auth::user(), $date, $data['staff']);

        return redirect()->route('admin.staff-attendance', ['date' => $date->toDateString()])->with('success', "Staff attendance saved for {$date->format('d M Y')}.");
    }

    public function month(Request $request)
    {
        $request->validate(['month' => 'nullable|date_format:Y-m']);
        $month  = Carbon::createFromFormat('!Y-m', $request->query('month') ?? today()->format('Y-m'));
        $end    = $month->copy()->endOfMonth()->startOfDay();
        $school = Auth::user()->institution;
        $staff  = $this->register->staff(Auth::user(), $month, $end);

        return view('staff.month', [
            'month'   => $month,
            'staff'   => $staff,
            'working' => array_flip($school->workingDays($month, $end)),
            'days'    => $this->register->days($school, $staff->modelKeys(), $month, $end),
        ]);
    }

    public function updateHours(Request $request)
    {
        // The start time is for the whole school, so it is not for someone who sees one campus.
        abort_if(Auth::user()->campus_id, 403);
        $data = $request->validate([
            'staff_starts_at'     => 'nullable|date_format:H:i',
            'staff_grace_minutes' => 'required|integer|min:0|max:240',
        ]);
        Auth::user()->institution->update($data);

        return back()->with('success', 'Late rule saved. It applies to days you save from now on.');
    }
}
