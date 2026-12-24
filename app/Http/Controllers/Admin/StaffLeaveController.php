<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\StaffLeave;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Leave requests of all staff, and the kinds of leave a school gives. */
class StaffLeaveController extends Controller
{
    public function __construct(private readonly StaffLeave $leave)
    {
    }

    public function index(Request $request)
    {
        $user  = Auth::user();
        $query = LeaveRequest::whereIn('user_id', User::forStaff($user)->staff()->select('id'))->with(['user.role', 'user.campus', 'type', 'decider']);

        return view('staff.leave', [
            'waiting' => (clone $query)->where('status', 'pending')->orderBy('from_date')->get(),
            'decided' => $query->where('status', '!=', 'pending')->latest('from_date')->latest('id')->paginate(25),
            'types'   => LeaveType::where('institution_id', $user->institution_id)->orderBy('id')->get(),
            'staff'   => User::forStaff($user)->staff()->where('is_active', true)->orderBy('name')->get()->filter(fn (User $person) => $this->mayDecideFor($person)),
        ]);
    }

    /** Leave agreed in person, for example for staff who do not sign in. */
    public function store(Request $request)
    {
        $data   = $request->validate(['user_id' => 'required|integer'] + self::requestRules());
        $person = User::forStaff(Auth::user())->staff()->where('is_active', true)->findOrFail($data['user_id']);
        abort_unless($this->mayDecideFor($person), 403);
        $this->leave->request($person, $data, Auth::user());

        return back()->with('success', "Leave recorded for {$person->name}.");
    }

    public function decide(Request $request, LeaveRequest $leaveRequest)
    {
        $person = $leaveRequest->user;
        abort_unless(User::forStaff(Auth::user())->whereKey($person->id)->exists() && $this->mayDecideFor($person), 403);
        $data = $request->validate([
            'status'        => ['required', Rule::in(['approved', 'rejected', 'cancelled'])],
            'decision_note' => 'nullable|string|max:255',
        ]);

        return $this->leave->decide($leaveRequest, $data['status'], Auth::user(), $data['decision_note'] ?? null)
            ? back()->with('success', "{$person->name}'s leave was {$data['status']}.")
            : back()->with('error', 'This request was already decided. Reload the page to see the result.');
    }

    public function storeType(Request $request)
    {
        LeaveType::create($this->validatedType($request) + ['institution_id' => Auth::user()->institution_id]);

        return back()->with('success', 'Leave type added.');
    }

    public function updateType(Request $request, LeaveType $type)
    {
        $this->ensureCanEdit($type);
        $type->update($this->validatedType($request, $type));

        return back()->with('success', 'Leave type saved.');
    }

    public function destroyType(LeaveType $type)
    {
        $this->ensureCanEdit($type);
        if ($type->requests()->exists()) {
            return back()->with('error', "{$type->name} has been used, so it cannot be deleted.");
        }
        $type->delete();

        return back()->with('success', 'Leave type deleted.');
    }

    /** The fields of a leave request, shared with the page where staff ask for leave. */
    public static function requestRules(): array
    {
        return [
            'leave_type_id' => ['required', Rule::exists('leave_types', 'id')->where('institution_id', Auth::user()->institution_id)],
            'from_date'     => ['required', 'date', 'after_or_equal:' . today()->subDays(60)->toDateString(), 'before_or_equal:' . today()->addYear()->toDateString()],
            'to_date'       => ['required', 'date', 'after_or_equal:from_date', 'before_or_equal:' . today()->addYear()->toDateString()],
            'is_half_day'   => 'boolean',
            'reason'        => 'nullable|string|max:500',
        ];
    }

    /** Nobody approves their own leave, except an admin, who may have no one above them. */
    private function mayDecideFor(User $person): bool
    {
        return Auth::user()->isAdmin() || !$person->is(Auth::user());
    }

    private function ensureCanEdit(LeaveType $type): void
    {
        $this->ensureSameInstitution($type->institution_id);
        abort_if(Auth::user()->campus_id, 403);
    }

    private function validatedType(Request $request, ?LeaveType $type = null): array
    {
        // Leave types are for the whole school, so they are not for someone who sees one campus.
        abort_if(Auth::user()->campus_id, 403);

        return $request->validateWithBag($type ? "type{$type->id}" : 'default', [
            'name'          => ['required', 'string', 'max:50', Rule::unique('leave_types')->where('institution_id', Auth::user()->institution_id)->ignore($type)],
            'days_per_year' => 'nullable|integer|min:0|max:366',
            'is_paid'       => 'required|boolean',
        ]);
    }
}
