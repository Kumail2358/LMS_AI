<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\Event;
use App\Models\Institution;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Notification;
use App\Models\Role;
use App\Models\StaffAttendance;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\SchoolTestCase;

class StaffAttendanceTest extends SchoolTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-18 09:00')); // a Wednesday
    }

    private function mark(User $person, array $row, string $date = '2026-11-18')
    {
        session()->forget('_old_input');
        $input = ['date' => $date];
        foreach ($row as $field => $value) {
            $input["staff[{$person->id}][{$field}]"] = $value;
        }

        return $this->submitForm(route('admin.staff-attendance', ['date' => $date]), route('admin.staff-attendance.save'), $input);
    }

    private function ask(array $data = [], string $type = 'Casual leave')
    {
        session()->forget('_old_input');

        return $this->submitForm(route('my-leave'), route('my-leave.store'), $data + [
            'leave_type_id' => LeaveType::where('institution_id', auth()->user()->institution_id)->where('name', $type)->value('id'),
            'from_date' => '2026-11-19', 'to_date' => '2026-11-19']);
    }

    private function decide(LeaveRequest $request, string $status, ?string $note = null)
    {
        return $this->from(route('admin.staff-leave'))->post(route('admin.staff-leave.decide', $request), ['status' => $status, 'decision_note' => $note]);
    }

    private function principal(?int $campusId = null): User
    {
        $school = $this->user('admin')->institution_id;

        return User::factory()->create(['institution_id' => $school, 'campus_id' => $campusId, 'role_id' => Role::where('institution_id', $school)->where('name', 'Principal')->value('id')]);
    }

    public function test_the_clock_decides_who_is_late(): void
    {
        $this->signIn('admin');
        $teacher = $this->user('teacher');
        $this->submitForm(route('admin.staff-attendance'), route('admin.staff-attendance.hours'), ['staff_starts_at' => '07:45', 'staff_grace_minutes' => 10])->assertSessionHasNoErrors();

        foreach (['07:55' => 'present', '07:56' => 'late'] as $time => $status) {
            $this->mark($teacher, ['status' => 'present', 'arrived_at' => $time])->assertSessionHasNoErrors();
            $this->assertSame($status, StaffAttendance::where('user_id', $teacher->id)->sole()->status);
        }
        $this->mark($teacher, ['status' => 'half_day', 'arrived_at' => '11:00', 'left_at' => '13:30'])->assertSessionHasNoErrors();
        $this->assertSame('half_day', StaffAttendance::where('user_id', $teacher->id)->sole()->status);
        $this->mark($teacher, ['status' => 'present', 'arrived_at' => '11:00', 'left_at' => '10:00'])->assertSessionHasErrors("staff.{$teacher->id}.left_at");
        $this->mark($teacher, ['status' => 'present', 'arrived_at' => '', 'left_at' => '13:00'])->assertSessionHasNoErrors();
        $this->mark($teacher, ['status' => 'absent', 'arrived_at' => '08:00'])->assertSessionHasNoErrors();
        $this->assertNull(StaffAttendance::where('user_id', $teacher->id)->sole()->arrived_at);

        $this->post(route('admin.staff-attendance.save'), ['date' => '2026-11-19', 'staff' => [$teacher->id => ['status' => 'present']]])->assertSessionHasErrors('date');
        $this->post(route('admin.staff-attendance.save'), ['date' => '2026-11-18', 'staff' => [$this->user('student')->id => ['status' => 'present']]]);
        $this->assertDatabaseMissing('staff_attendance', ['user_id' => $this->user('student')->id]);

        $this->actingAs($teacher)->get(route('my-leave'))->assertOk()->assertSee('Absent: 1');
    }

    public function test_leave_is_asked_for_approved_and_shown_in_the_register(): void
    {
        $teacher = $this->signIn('teacher');
        $this->ask(['from_date' => '2026-11-20', 'to_date' => '2026-11-24', 'reason' => 'Family wedding'])->assertSessionHasNoErrors();
        $request = LeaveRequest::sole();
        $this->assertSame([4.0, 'pending'], [$request->days, $request->status], 'Sunday is not a school day.');
        $this->get(route('my-leave'))->assertSee('6 left')->assertSee('4 waiting');
        $this->assertSame('New leave request', Notification::where('user_id', $this->user('admin')->id)->latest('id')->first()->title);
        $this->get(route('admin.staff-leave'))->assertForbidden();
        $this->decide($request, 'approved')->assertForbidden();

        $this->signIn('admin');
        $this->get(route('admin.staff-leave'))->assertOk()->assertSee('Family wedding');
        $this->decide($request, 'approved', 'Enjoy')->assertSessionHas('success');
        $this->decide($request, 'rejected')->assertSessionHas('error');
        $this->assertStringContainsString('approved: Enjoy', Notification::where('user_id', $teacher->id)->latest('id')->first()->body);

        $this->travelTo(Carbon::parse('2026-11-24 09:00'));
        $this->get(route('admin.staff-attendance'))->assertOk()->assertSee('20 Nov 2026 to 24 Nov 2026')->assertSee('On leave');
        $page = $this->submitForm(route('admin.staff-attendance'), route('admin.staff-attendance.save'));
        $page->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('staff_attendance', ['user_id' => $teacher->id]);

        // Came in after all on the 23rd, and marked absent by mistake on the 21st.
        $this->mark($teacher, ['status' => 'present'], '2026-11-23');
        $this->mark($teacher, ['status' => 'absent'], '2026-11-21');
        $days = app(\App\Services\StaffRegister::class)->days($teacher->institution, [$teacher->id], Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))[$teacher->id];
        $this->assertSame(['2026-11-20' => 'leave', '2026-11-21' => 'leave', '2026-11-23' => 'present', '2026-11-24' => 'leave'], $days->map(fn ($day) => $day['status'])->all());
        $this->get(route('admin.staff-attendance.month'))->assertOk()->assertSee($teacher->name);

        $this->decide($request, 'cancelled')->assertSessionHas('success');
        $this->actingAs($teacher)->get(route('my-leave'))->assertSee('10 left');
    }

    public function test_leave_can_be_given_from_the_register(): void
    {
        $admin   = $this->signIn('admin');
        $teacher = $this->user('teacher');
        $casual  = LeaveType::where('institution_id', $admin->institution_id)->where('name', 'Casual leave')->sole();
        $kind    = "staff.{$teacher->id}.leave_type_id";
        $this->mark($teacher, ['status' => 'absent'])->assertSessionHasNoErrors();

        // Without a kind nothing changes, for anyone on the page.
        $this->mark($teacher, ['status' => 'leave'])->assertSessionHasErrors([$kind => "{$teacher->name}: choose the kind of leave."]);
        $this->assertSame('absent', StaffAttendance::where('user_id', $teacher->id)->sole()->status);
        $other = Institution::create(['name' => 'Other', 'code' => 'OTH'])->leaveTypes()->first();
        $this->mark($teacher, ['status' => 'leave', 'leave_type_id' => $other->id])->assertSessionHasErrors($kind);
        $casual->update(['days_per_year' => 0]);
        $this->mark($teacher, ['status' => 'leave', 'leave_type_id' => $casual->id])->assertSessionHasErrors($kind);
        $casual->update(['days_per_year' => 10]);
        $this->assertSame(0, LeaveRequest::count());

        $this->mark($teacher, ['status' => 'leave', 'leave_type_id' => $casual->id, 'remarks' => 'Fever'])->assertSessionHasNoErrors();
        $leave = LeaveRequest::sole();
        $this->assertSame([$teacher->id, 'approved', 1.0, 'Fever', '2026-11-18'], [$leave->user_id, $leave->status, $leave->days, $leave->reason, $leave->from_date->toDateString()]);
        $this->assertDatabaseMissing('staff_attendance', ['user_id' => $teacher->id]);

        // Saving the page again does not record it twice.
        session()->forget('_old_input');
        $this->submitForm(route('admin.staff-attendance'), route('admin.staff-attendance.save'))->assertSessionHasNoErrors();
        $this->assertSame(1, LeaveRequest::count());
    }

    public function test_nobody_puts_themselves_on_leave_from_the_register_except_an_admin(): void
    {
        $this->actingAs($principal = $this->principal());
        $type = LeaveType::where('institution_id', $principal->institution_id)->value('id');
        $row  = ['status' => 'leave', 'leave_type_id' => $type];

        $this->get(route('admin.staff-attendance'))->assertOk()->assertDontSee("staff[{$principal->id}][leave_type_id]", false)->assertSee("staff[{$this->user('teacher')->id}][leave_type_id]", false);
        $this->post(route('admin.staff-attendance.save'), ['date' => '2026-11-18', 'staff' => [$principal->id => $row]])->assertSessionHasErrors("staff.{$principal->id}.leave_type_id");
        // A Sunday, and a day too long ago.
        foreach (['2026-11-15', '2026-09-01'] as $date) {
            $this->post(route('admin.staff-attendance.save'), ['date' => $date, 'staff' => [$this->user('teacher')->id => $row]])->assertSessionHasErrors();
        }
        $this->assertSame(0, LeaveRequest::count());

        $admin = $this->signIn('admin');
        $this->mark($admin, $row)->assertSessionHasNoErrors();
        $this->assertSame($admin->id, LeaveRequest::sole()->user_id);
    }

    public function test_requests_that_cannot_be_granted_are_refused(): void
    {
        $admin   = $this->user('admin');
        $teacher = $this->signIn('teacher');
        Event::create(['institution_id' => $admin->institution_id, 'created_by' => $admin->id, 'title' => 'Iqbal Day', 'is_holiday' => true, 'starts_at' => '2026-11-26 00:00', 'ends_at' => '2026-11-26 23:59']);

        $this->ask(['from_date' => '2026-11-26', 'to_date' => '2026-11-26'])->assertSessionHasErrors('from_date');
        $this->ask(['from_date' => '2026-11-22', 'to_date' => '2026-11-22'])->assertSessionHasErrors('from_date');
        $this->ask(['from_date' => '2026-12-30', 'to_date' => '2027-01-02'])->assertSessionHasErrors('to_date');
        $this->ask(['from_date' => '2026-11-19', 'to_date' => '2026-11-20', 'is_half_day' => 1])->assertSessionHasErrors('to_date');
        $this->ask(['from_date' => '2026-12-01', 'to_date' => '2026-12-14'])->assertSessionHasErrors('leave_type_id');
        $this->ask(['from_date' => '2026-12-01', 'to_date' => '2026-12-14'], 'Unpaid leave')->assertSessionHasNoErrors();
        $this->ask(['from_date' => '2026-12-14', 'to_date' => '2026-12-15'])->assertSessionHasErrors('from_date');
        $this->ask(['is_half_day' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0.5, LeaveRequest::latest('id')->first()->days);
        $this->get(route('my-leave'))->assertSee('9.5 left');

        $other = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $this->post(route('my-leave.store'), ['leave_type_id' => $other->leaveTypes()->first()->id, 'from_date' => '2026-11-25', 'to_date' => '2026-11-25'])->assertSessionHasErrors('leave_type_id');

        foreach (['student', 'parent'] as $role) {
            $this->signIn($role);
            $this->get(route('my-leave'))->assertForbidden();
            $this->post(route('my-leave.store'))->assertForbidden();
        }
    }

    public function test_staff_can_take_leave_back_only_before_it_starts(): void
    {
        $this->signIn('teacher');
        $this->ask();
        $request = LeaveRequest::sole();
        $this->actingAs($this->principal())->post(route('my-leave.cancel', $request))->assertForbidden();
        $this->decide($request, 'approved')->assertSessionHas('success');

        $this->travelTo(Carbon::parse('2026-11-19 09:00'));
        $this->signIn('teacher');
        $this->post(route('my-leave.cancel', $request))->assertSessionHas('error');
        $this->travelTo(Carbon::parse('2026-11-18 09:00'));
        $this->post(route('my-leave.cancel', $request))->assertSessionHas('success');
        $this->assertSame('cancelled', $request->fresh()->status);
    }

    public function test_nobody_approves_their_own_leave_except_an_admin(): void
    {
        $principal = $this->principal();
        $this->actingAs($principal);
        $this->ask();
        $request = LeaveRequest::sole();
        $this->get(route('admin.staff-leave'))->assertOk()->assertSee('Someone else must decide');
        $this->decide($request, 'approved')->assertForbidden();
        $this->post(route('admin.staff-leave.store'), ['user_id' => $principal->id, 'leave_type_id' => $request->leave_type_id, 'from_date' => '2026-11-25', 'to_date' => '2026-11-25'])->assertForbidden();

        $admin = $this->signIn('admin');
        $this->ask();
        $this->decide(LeaveRequest::where('user_id', $admin->id)->sole(), 'approved')->assertSessionHas('success');
    }

    public function test_a_campus_manager_sees_only_their_own_staff(): void
    {
        $teacher = $this->user('teacher');
        $here    = Campus::create(['institution_id' => $teacher->institution_id, 'name' => 'Gulshan']);
        $teacher->update(['campus_id' => Campus::where('name', 'Main Campus')->value('id')]);
        $this->actingAs($teacher);
        $this->ask();
        $manager = $this->principal($here->id);

        $this->actingAs($manager)->get(route('admin.staff-attendance'))->assertOk()->assertDontSee($teacher->name)->assertDontSee('Late Rule');
        $this->get(route('admin.staff-leave'))->assertOk()->assertDontSee($teacher->name)->assertDontSee('Kinds of Leave');
        $this->decide(LeaveRequest::sole(), 'approved')->assertForbidden();
        $this->put(route('admin.staff-attendance.hours'), ['staff_starts_at' => '08:00', 'staff_grace_minutes' => 0])->assertForbidden();
        $this->post(route('admin.staff-leave.types.store'), ['name' => 'X', 'is_paid' => 1])->assertForbidden();
        $this->post(route('admin.staff-attendance.save'), ['date' => '2026-11-18', 'staff' => [$teacher->id => ['status' => 'absent']]]);
        $this->assertSame(0, StaffAttendance::count());
        $this->assertSame(0, Notification::where('user_id', $manager->id)->count());
    }

    public function test_leave_types_can_be_changed_but_not_deleted_once_used(): void
    {
        $this->signIn('teacher');
        $this->ask();
        $this->signIn('admin');
        [$casual, $sick] = LeaveType::where('institution_id', auth()->user()->institution_id)->orderBy('id')->get()->all();

        $this->submitForm(route('admin.staff-leave'), route('admin.staff-leave.types.store'), ['name' => 'Hajj leave', 'days_per_year' => 40])->assertSessionHasNoErrors();
        $this->submitForm(route('admin.staff-leave'), route('admin.staff-leave.types.update', $casual), ['name' => 'Sick leave'])->assertSessionHasErrorsIn("type{$casual->id}", 'name');
        $this->get(route('admin.staff-leave'))->assertSee('has already been taken');
        $this->submitForm(route('admin.staff-leave'), route('admin.staff-leave.types.update', $casual), ['days_per_year' => 12])->assertSessionHasNoErrors();
        $this->delete(route('admin.staff-leave.types.destroy', $casual))->assertSessionHas('error');
        $this->delete(route('admin.staff-leave.types.destroy', $sick))->assertSessionHas('success');
        $this->assertSame(['Casual leave', 'Unpaid leave', 'Hajj leave'], LeaveType::where('institution_id', auth()->user()->institution_id)->orderBy('id')->pluck('name')->all());

        $other = Institution::create(['name' => 'Other', 'code' => 'OTH'])->leaveTypes()->first();
        $this->put(route('admin.staff-leave.types.update', $other), ['name' => 'Mine', 'is_paid' => 1])->assertForbidden();
    }

    public function test_support_staff_need_no_email(): void
    {
        $this->signIn('admin');
        $this->submitForm('/admin/roles', route('admin.roles.store'), ['name' => 'Support staff'])->assertSessionHasNoErrors();
        $role = Role::where('name', 'Support staff')->sole();

        $this->submitForm('/admin/users/create', route('admin.users.store'), ['name' => 'Rashid Khan', 'role_id' => $role->id, 'email' => ''])->assertSessionHas('success', 'Rashid Khan was added. They cannot sign in without an email address.');
        $guard = User::where('name', 'Rashid Khan')->sole();
        $this->submitForm(route('admin.users.edit', $guard), route('admin.users.update', $guard), ['phone' => '0300 7654321'])->assertSessionHasNoErrors();
        $accountant = Role::where('name', 'Accountant')->value('id');
        $this->submitForm(route('admin.users.edit', $guard), route('admin.users.update', $guard), ['role_id' => $accountant])->assertSessionHasErrors('email');
        session()->forget('_old_input');
        $this->submitForm('/admin/users/create', route('admin.users.store'), ['name' => 'No Email', 'role_id' => $accountant, 'email' => ''])->assertSessionHasErrors('email');

        $this->mark($guard, ['status' => 'present'])->assertSessionHasNoErrors();
        session()->forget('_old_input');
        $this->submitForm(route('admin.staff-leave'), route('admin.staff-leave.store'), ['user_id' => $guard->id, 'from_date' => '2026-11-19', 'to_date' => '2026-11-19'])->assertSessionHasNoErrors();
        $this->assertSame('approved', LeaveRequest::where('user_id', $guard->id)->sole()->status);
    }

    public function test_someone_who_left_stays_in_the_months_they_worked(): void
    {
        $this->signIn('admin');
        $teacher = $this->user('teacher');
        $this->mark($teacher, ['status' => 'present']);
        $teacher->update(['is_active' => false]);
        $this->get(route('admin.staff-attendance.month'))->assertSee($teacher->name);
        $this->get(route('admin.staff-attendance.month', ['month' => '2026-10']))->assertDontSee($teacher->name);
    }
}
