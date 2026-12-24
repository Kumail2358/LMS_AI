<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\Institution;
use App\Models\LeaveType;
use App\Models\Notification;
use App\Models\Payslip;
use App\Models\Role;
use App\Models\Salary;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Services\StaffLeave;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\SchoolTestCase;

class PayrollTest extends SchoolTestCase
{
    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-01 09:00'));
        $this->teacher = $this->user('teacher');
    }

    /** 30,000 basic and 6,000 house rent: 1,200 a day when divided by 30. */
    private function salary(array $data = [], ?User $person = null): Salary
    {
        $person ??= $this->teacher;

        return Salary::updateOrCreate(['user_id' => $person->id], $data + ['basic' => 30000, 'items' => [
            ['name' => 'House rent', 'kind' => 'allowance', 'amount' => 6000], ['name' => 'Income tax', 'kind' => 'deduction', 'amount' => 500]]]);
    }

    private function mark(string $date, string $status, ?User $person = null): void
    {
        StaffAttendance::updateOrCreate(['user_id' => ($person ?? $this->teacher)->id, 'date' => Carbon::parse($date)], ['status' => $status]);
    }

    private function leave(string $from, string $to, string $type, bool $half = false): void
    {
        $id = LeaveType::where('institution_id', $this->teacher->institution_id)->where('name', $type)->value('id');
        app(StaffLeave::class)->request($this->teacher, ['leave_type_id' => $id, 'from_date' => $from, 'to_date' => $to, 'is_half_day' => $half], $this->user('admin'));
    }

    private function prepare(string $month = '2026-11'): Payslip
    {
        $this->submitForm(route('admin.payroll', ['month' => $month]), route('admin.payroll.prepare'))->assertSessionHas('success');

        return $this->slip();
    }

    private function slip(): Payslip
    {
        return Payslip::where('user_id', $this->teacher->id)->sole();
    }

    private function finalise()
    {
        return $this->submitForm(route('admin.payroll', ['month' => '2026-11']), route('admin.payroll.finalise'));
    }

    private function manager(?int $campusId = null): User
    {
        $role = Role::create(['institution_id' => $this->teacher->institution_id, 'name' => 'Payroll officer', 'permissions' => ['payroll.manage']]);

        return User::factory()->create(['institution_id' => $role->institution_id, 'role_id' => $role->id, 'campus_id' => $campusId]);
    }

    public function test_a_month_closes_from_attendance_and_leave(): void
    {
        $this->signIn('admin');
        $this->submitForm(route('admin.salaries.edit', $this->teacher), route('admin.salaries.update', $this->teacher), [
            'basic' => 30000, 'account' => '0012345678901234', 'items[0][name]' => 'House rent', 'items[0][amount]' => 6000,
            'items[1][name]' => 'Income tax', 'items[1][kind]' => 'deduction', 'items[1][amount]' => 500])->assertSessionHasNoErrors();

        $this->mark('2026-11-02', 'present');
        $this->mark('2026-11-03', 'absent');                       // 1 day
        $this->mark('2026-11-04', 'half_day');                     // half a day
        $this->mark('2026-11-08', 'absent');                       // Sunday, costs nothing
        $this->leave('2026-11-05', '2026-11-06', 'Casual leave');  // paid
        $this->leave('2026-11-09', '2026-11-10', 'Unpaid leave');  // 2 days
        $this->mark('2026-11-10', 'present');                      // came in after all, so 1 day
        $this->leave('2026-11-11', '2026-11-11', 'Casual leave', true);
        $this->mark('2026-11-11', 'half_day');                     // covered by paid leave
        $this->leave('2026-11-12', '2026-11-12', 'Sick leave', true);
        $this->mark('2026-11-12', 'absent');                       // half is covered, half a day

        $slip = $this->prepare();
        $this->assertEquals([
            ['label' => 'Basic salary', 'amount' => 30000], ['label' => 'House rent', 'amount' => 6000],
            ['label' => 'Absent: 2 day(s)', 'amount' => -2400], ['label' => 'Unpaid leave: 1 day(s)', 'amount' => -1200],
            ['label' => 'Income tax', 'amount' => -500]], $slip->lines);
        $this->assertSame([36000.0, 4100.0, 31900.0, 'draft'], [$slip->earnings, $slip->deductions, $slip->net, $slip->status]);
        $this->get(route('admin.payroll', ['month' => '2026-11']))->assertOk()->assertSee('Rs. 31,900.00')->assertSee('are not marked in the staff register');

        // Drafts are private to the office.
        $this->actingAs($this->teacher)->get(route('payslips'))->assertOk()->assertDontSee('November 2026');
        $this->get(route('payslips.show', $slip))->assertForbidden();

        $this->signIn('admin');
        $this->submitForm(route('admin.payroll.show', $slip), route('admin.payroll.update', $slip), [
            'adjustments[0][label]' => 'Eid bonus', 'adjustments[0][amount]' => 5000,
            'adjustments[1][label]' => 'Advance', 'adjustments[1][kind]' => 'take', 'adjustments[1][amount]' => 2000])->assertSessionHasNoErrors();
        $this->assertSame(34900.0, $this->prepare()->net, 'Lines added by hand stay.');
        $this->submitForm(route('admin.payroll.show', $slip), route('admin.payroll.update', $slip))->assertSessionHasNoErrors();
        $this->assertSame(34900.0, $this->slip()->net, 'Saving the page unchanged changes nothing.');

        $this->finalise()->assertSessionHas('success');
        $this->assertSame('Payslip ready', Notification::where('user_id', $this->teacher->id)->latest('id')->first()->title);
        $this->submitForm(route('admin.payroll', ['month' => '2026-11']), route('admin.payroll.pay'), ['slips' => [$slip->id]])->assertSessionHasNoErrors();
        $this->assertSame(['paid', '2026-12-01'], [$this->slip()->status, $this->slip()->paid_on->toDateString()]);

        // A closed month does not move.
        $this->mark('2026-11-02', 'absent');
        $this->salary(['basic' => 90000]);
        $this->post(route('admin.payroll.prepare'), ['month' => '2026-11'])->assertSessionHas('error');
        $this->put(route('admin.payroll.update', $slip), ['adjustments' => []])->assertSessionHas('error');
        $this->assertSame(34900.0, $this->slip()->net);

        $this->actingAs($this->teacher)->get(route('payslips'))->assertSee('November 2026');
        $this->get(route('payslips.show', $slip))->assertOk()->assertSee('Rs. 34,900.00')->assertSee('0012345678901234');
    }

    public function test_changes_after_the_draft_must_be_seen_before_it_is_final(): void
    {
        $this->signIn('admin');
        $this->salary();
        $this->prepare();
        $this->mark('2026-11-03', 'absent');
        $this->finalise()->assertSessionHas('error', fn (string $error) => str_contains($error, $this->teacher->name));
        $this->assertSame(['draft', 34300.0], [$this->slip()->status, $this->slip()->net]);
        $this->finalise()->assertSessionHas('success');

        $this->post(route('admin.payroll.reopen', $this->slip()))->assertSessionHas('success');
        $this->assertSame('draft', $this->slip()->status);
        $this->put(route('admin.payroll.update', $this->slip()), ['adjustments' => [['label' => 'Loan', 'kind' => 'take', 'amount' => 90000]]])->assertSessionHasNoErrors();
        $this->finalise()->assertSessionHas('error', fn (string $error) => str_contains($error, 'Deductions are more'));
        $this->assertSame('draft', $this->slip()->status);
    }

    public function test_the_school_sets_the_deduction_rules(): void
    {
        $this->signIn('admin');
        $this->salary(['items' => []]);
        foreach (['02', '03', '04', '05', '06', '07', '09'] as $day) {
            $this->mark("2026-11-{$day}", 'late');
        }
        $this->assertSame(30000.0, $this->prepare()->net);

        $this->submitForm(route('admin.salaries'), route('admin.salaries.rules'), ['payroll_days' => 25, 'payroll_lates_per_day' => 3])->assertSessionHasNoErrors();
        $this->assertSame(27600.0, $this->prepare()->net, 'Seven late days cost two days of 1,200.');
    }

    public function test_joining_and_leaving_part_way_pays_part_of_the_month(): void
    {
        $this->signIn('admin');
        $this->salary(['starts_on' => '2026-11-16']);
        $this->mark('2026-11-03', 'absent');
        $slip = $this->prepare();
        $this->assertSame([18000.0, 17500.0, 13], [$slip->earnings, $slip->net, $slip->days['working']]);
        $this->assertSame('Basic salary (16 Nov to 30 Nov)', $slip->lines[0]['label']);

        // Switched off after the last day, and still paid for it.
        $this->salary(['starts_on' => null, 'ends_on' => '2026-11-10']);
        $this->teacher->update(['is_active' => false]);
        $this->assertSame(12000.0, $this->prepare()->earnings);

        // Never below nothing because of absence.
        foreach (range(2, 10) as $day) {
            $this->mark(sprintf('2026-11-%02d', $day), 'absent');
        }
        $this->assertGreaterThanOrEqual(0, collect($this->prepare()->lines)->where('label', '!=', 'Income tax')->sum('amount'));

        $this->salary(['ends_on' => '2026-10-31']);
        $this->post(route('admin.payroll.prepare'), ['month' => '2026-11']);
        $this->assertSame(0, Payslip::count());
        $this->post(route('admin.payroll.prepare'), ['month' => '2027-01'])->assertSessionHasErrors('month');
    }

    public function test_payroll_stays_with_the_right_people(): void
    {
        $this->salary();
        $this->signIn('admin');
        $slip    = $this->prepare();
        $manager = $this->manager();
        $this->salary([], $manager);

        // Runs the payroll, but not their own pay.
        $this->actingAs($manager);
        $this->get(route('admin.salaries.edit', $this->teacher))->assertOk();
        $this->get(route('admin.salaries.edit', $manager))->assertForbidden();
        $this->put(route('admin.salaries.update', $manager), ['basic' => 999999])->assertForbidden();
        $this->post(route('admin.payroll.prepare'), ['month' => '2026-11'])->assertSessionHas('success');
        $own = Payslip::where('user_id', $manager->id)->sole();
        $this->get(route('admin.payroll.show', $own))->assertOk()->assertSee('Someone else must change your own payslip');
        $this->put(route('admin.payroll.update', $own), ['adjustments' => [['label' => 'Gift', 'amount' => 1]]])->assertForbidden();
        $this->post(route('admin.payroll.reopen', $own))->assertForbidden();

        // Another campus.
        $campus = Campus::create(['institution_id' => $manager->institution_id, 'name' => 'Gulshan']);
        $manager->update(['campus_id' => $campus->id]);
        $this->get(route('admin.payroll', ['month' => '2026-11']))->assertOk()->assertDontSee($this->teacher->name);
        $this->get(route('admin.payroll.show', $slip))->assertForbidden();
        $this->get(route('payslips.show', $slip))->assertForbidden();
        $this->put(route('admin.salaries.update', $this->teacher), ['basic' => 1])->assertForbidden();
        $this->put(route('admin.salaries.rules'), ['payroll_days' => 30, 'payroll_lates_per_day' => 0])->assertForbidden();
        Payslip::query()->update(['status' => 'final']);
        $this->post(route('admin.payroll.pay'), ['month' => '2026-11', 'paid_on' => '2026-12-01', 'slips' => [$slip->id]]);
        $this->assertSame('final', $slip->fresh()->status);

        // Another school, and people without the permission.
        $other = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $this->actingAs(User::factory()->create(['institution_id' => $other->id, 'role_id' => $this->user('admin')->role_id]));
        $this->get(route('admin.payroll.show', $slip))->assertForbidden();
        $this->get(route('payslips.show', $slip))->assertForbidden();
        foreach (['student', 'parent'] as $role) {
            $this->signIn($role);
            $this->get(route('payslips'))->assertForbidden();
            $this->get(route('payslips.show', $slip))->assertForbidden();
        }
        $this->assertFalse(Role::where('name', 'Accountant')->first()->grants('payroll.manage'), 'An admin decides who sees salaries.');
    }

    public function test_the_excel_list_keeps_account_numbers(): void
    {
        $this->signIn('admin');
        $this->salary(['account' => '0012345678901234567']);
        $this->prepare();
        $file = tempnam(sys_get_temp_dir(), 'pay');
        file_put_contents($file, $this->get(route('admin.payroll.download', ['month' => '2026-11']))->assertOk()->streamedContent());
        $row = IOFactory::createReader('Xlsx')->load($file)->getActiveSheet()->rangeToArray('A2:H2', null, false, false)[0];
        unlink($file);
        $this->assertSame([$this->teacher->name, '0012345678901234567', 'Draft'], [$row[0], $row[3], $row[4]]);
        $this->assertEquals([36000, 500, 35500], array_slice($row, 5));
    }

    public function test_salary_forms_refuse_half_filled_lines_and_removal_keeps_final_payslips(): void
    {
        $this->signIn('admin');
        $form = [route('admin.salaries.edit', $this->teacher), route('admin.salaries.update', $this->teacher)];
        $this->submitForm(...[...$form, ['basic' => 30000, 'items[0][name]' => 'Rent']])->assertSessionHasErrors('items.0.amount');
        session()->forget('_old_input');
        $this->submitForm(...[...$form, ['basic' => 30000, 'items[0][amount]' => 50]])->assertSessionHasErrors('items.0.name');
        session()->forget('_old_input');
        $this->submitForm(...[...$form, ['basic' => 0]])->assertSessionHasErrors('basic');

        $this->salary();
        $this->prepare();
        $this->finalise();
        $this->delete(route('admin.salaries.destroy', $this->teacher))->assertSessionHas('success');
        $this->assertSame([0, 1], [Salary::count(), Payslip::count()]);
    }
}
