<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\StaffLeaveController;
use App\Models\LeaveRequest;
use App\Services\StaffLeave;
use App\Services\StaffRegister;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/** A member of staff's own attendance and leave. */
class MyLeaveController extends Controller
{
    public function index(Request $request, StaffLeave $leave, StaffRegister $register)
    {
        abort_unless(Auth::user()->isStaff(), 403);
        $request->validate(['month' => 'nullable|date_format:Y-m']);
        $user  = Auth::user();
        $month = Carbon::createFromFormat('!Y-m', $request->query('month') ?? today()->format('Y-m'));

        return view('staff.mine', [
            'month'    => $month,
            'days'     => $register->days($user->institution, [$user->id], $month, $month->copy()->endOfMonth()->startOfDay())[$user->id],
            'balances' => $leave->balances($user, today()->year),
            'requests' => LeaveRequest::where('user_id', $user->id)->with('type')->latest('from_date')->latest('id')->paginate(15)->withQueryString(),
        ]);
    }

    public function store(Request $request, StaffLeave $leave)
    {
        abort_unless(Auth::user()->isStaff(), 403);
        $leave->request(Auth::user(), $request->validate(StaffLeaveController::requestRules()));

        return redirect()->route('my-leave')->with('success', 'Your leave request was sent.');
    }

    public function cancel(LeaveRequest $leaveRequest, StaffLeave $leave)
    {
        abort_unless($leaveRequest->user_id === Auth::id(), 403);

        return $leaveRequest->canBeWithdrawn() && $leave->decide($leaveRequest, 'cancelled', Auth::user())
            ? back()->with('success', 'Your leave was cancelled.')
            : back()->with('error', 'This leave can no longer be cancelled here. Ask the school office.');
    }
}
