<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Leave requests, approval and balances. Balances run from January to December. */
class StaffLeave
{
    /** How many days back leave can still be recorded. */
    public const DAYS_BACK = 60;

    public function __construct(private readonly Messenger $messenger)
    {
    }

    /** @return Collection<int, array{type: LeaveType, taken: float, waiting: float, left: ?float}> by leave type id; "left" is null when there is no limit */
    public function balances(User $user, int $year): Collection
    {
        $days = LeaveRequest::where('user_id', $user->id)->whereIn('status', ['approved', 'pending'])
            ->whereDate('from_date', '>=', "{$year}-01-01")->whereDate('from_date', '<=', "{$year}-12-31")
            ->get()->groupBy('leave_type_id');

        return LeaveType::where('institution_id', $user->institution_id)->orderBy('id')->get()->keyBy('id')->map(function (LeaveType $type) use ($days) {
            $taken   = ($days[$type->id] ?? collect())->where('status', 'approved')->sum('days');
            $waiting = ($days[$type->id] ?? collect())->where('status', 'pending')->sum('days');

            return ['type' => $type, 'taken' => $taken, 'waiting' => $waiting,
                'left' => $type->days_per_year === null ? null : max(0, $type->days_per_year - $taken - $waiting)];
        });
    }

    /**
     * Ask for leave, or record leave already agreed when $approver is given.
     *
     * @param array{leave_type_id: int, from_date: string, to_date: string, is_half_day?: bool, reason?: ?string} $data
     */
    public function request(User $user, array $data, ?User $approver = null): LeaveRequest
    {
        return DB::transaction(function () use ($user, $data, $approver) {
            $this->lock($user);
            $from = Carbon::parse($data['from_date'])->startOfDay();
            $to   = Carbon::parse($data['to_date'])->startOfDay();
            $half = !empty($data['is_half_day']);

            $this->refuseIf($from->year !== $to->year, 'to_date', 'Leave is counted by calendar year. Send one request for each year.');
            $this->refuseIf($half && !$from->equalTo($to), 'to_date', 'A half day must start and end on the same date.');
            $this->refuseIf(LeaveRequest::where('user_id', $user->id)->whereIn('status', ['pending', 'approved'])->between($from, $to)->exists(),
                'from_date', 'There is already a leave request for some of these days.');

            $days = count($user->institution->workingDays($from, $to));
            $this->refuseIf($days === 0, 'from_date', 'The school is closed on these days, so no leave is needed.');
            $days = $half ? 0.5 : $days;

            ['type' => $type, 'left' => $left] = $this->balances($user, $from->year)[$data['leave_type_id']];
            $this->refuseIf($left !== null && $days > $left, 'leave_type_id', "This needs {$days} day(s), and only {$left} day(s) of {$type->name} are left in {$from->year}.");

            $request = LeaveRequest::create([
                'user_id' => $user->id, 'leave_type_id' => $type->id, 'from_date' => $from, 'to_date' => $to, 'is_half_day' => $half, 'days' => $days,
                'reason'  => $data['reason'] ?? null,
            ] + ($approver ? ['status' => 'approved', 'decided_by' => $approver->id, 'decided_at' => now()] : ['status' => 'pending']));
            $request->setRelation('user', $user)->setRelation('type', $type);

            $approver
                ? $this->tell(collect([$user]), $request, 'Leave recorded', "{$type->name} for {$request->period} was recorded for you.")
                : $this->tell($this->managersOf($user), $request, 'New leave request', "{$user->name} asked for {$type->name}: {$request->period}.");

            return $request;
        });
    }

    /** Move a request to approved, rejected or cancelled. Returns false when someone else already dealt with it. */
    public function decide(LeaveRequest $request, string $status, User $by, ?string $note = null): bool
    {
        return DB::transaction(function () use ($request, $status, $by, $note) {
            $this->lock($request->user);
            $request->refresh();

            if (!in_array($request->status, $status === 'cancelled' ? ['pending', 'approved'] : ['pending'], true)) {
                return false;
            }
            $request->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);

            $text = "{$request->type->name} for {$request->period} was {$status}" . ($note ? ": {$note}" : '.');
            $by->is($request->user)
                ? $this->tell($this->managersOf($by), $request, 'Leave cancelled', "{$by->name} cancelled {$request->type->name} for {$request->period}.")
                : $this->tell(collect([$request->user]), $request, 'Leave ' . $status, $text);

            return true;
        });
    }

    /** Nobody approves their own leave, except an admin, who may have no one above them. */
    public function mayDecide(User $by, User $person): bool
    {
        return $by->isAdmin() || !$person->is($by);
    }

    /** @return Collection<int, User> people who can decide on this person's leave */
    private function managersOf(User $user): Collection
    {
        return User::where('institution_id', $user->institution_id)->staff()->whereKeyNot($user->id)->with('role')->get()
            ->filter(fn (User $manager) => $manager->hasPermission('staff.manage') && ($manager->campus_id === null || $manager->campus_id === $user->campus_id));
    }

    private function tell(Collection $users, LeaveRequest $request, string $title, string $body): void
    {
        $this->messenger->send($request->user->institution, 'leave', [['student' => null, 'users' => $users, 'title' => $title, 'body' => $body]]);
    }

    /** One change at a time per person, so two requests cannot use the same days. */
    private function lock(User $user): void
    {
        User::whereKey($user->id)->lockForUpdate()->first();
    }

    private function refuseIf(bool $problem, string $field, string $message): void
    {
        if ($problem) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
