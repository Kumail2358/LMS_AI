<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Campus;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\SchoolTestCase;

class StaffRolesTest extends SchoolTestCase
{
    private function school(): int
    {
        return $this->user('admin')->institution_id;
    }

    private function signInWith(array $permissions, ?Campus $campus = null): User
    {
        $role = Role::create(['name' => 'Test role', 'institution_id' => $this->school(), 'permissions' => $permissions]);
        $user = User::factory()->create(['institution_id' => $this->school(), 'role_id' => $role->id, 'campus_id' => $campus?->id]);
        $this->actingAs($user);

        return $user;
    }

    private function secondCampus(): Campus
    {
        return Campus::create(['institution_id' => $this->school(), 'name' => 'Gulshan']);
    }

    private function studentAt(Campus $campus, string $name): Student
    {
        $user = User::factory()->create(['name' => $name, 'institution_id' => $this->school(), 'role_id' => $this->user('student')->role_id]);

        return Student::create(['user_id' => $user->id, 'institution_id' => $this->school(), 'campus_id' => $campus->id,
            'grade_level_id' => GradeLevel::where('name', 'Class 7')->value('id'), 'student_id' => "S-{$user->id}"]);
    }

    private function invoiceFor(Student $student): Invoice
    {
        return Invoice::create(['institution_id' => $this->school(), 'student_id' => $student->id, 'fee_type_id' => FeeType::first()->id,
            'amount' => 100, 'net_amount' => 100, 'due_date' => today()]);
    }

    public static function officePages(): array
    {
        return [
            ['admissions.manage', ['/admin/admissions']],
            ['academics.manage', ['/admin/academic-years', '/admin/grade-levels', '/admin/departments', '/admin/subjects', '/admin/class-sections', '/admin/courses', '/admin/timetable', '/admin/timetable/periods', '/diary', '/teaching-plan', '/question-bank', '/quizzes']],
            ['students.manage', ['/admin/students/{student}/edit', '/admin/students/import', '/admin/promotion']],
            ['students.view', ['/admin/students', '/records/{student}', '/records/{student}/print']],
            ['attendance.manage', ['/class-attendance', '/class-attendance/1', '/class-attendance/1/month']],
            ['staff.manage', ['/admin/staff-attendance', '/admin/staff-attendance/month', '/admin/staff-devices', '/admin/staff-leave']],
            ['payroll.manage', ['/admin/payroll', '/admin/payroll/salaries', '/admin/payroll/download']],
            ['certificates.manage', ['/admin/certificates', '/admin/certificates/templates']],
            ['expenses.manage', ['/admin/expenses', '/admin/expenses/download']],
            ['finance.view', ['/admin/finance', '/admin/finance/year']],
            ['reports.view', ['/admin/reports']],
            ['exams.manage', ['/admin/exams']],
            ['messages.manage', ['/admin/messages']],
            ['fees.view', ['/admin/fee-management', '/admin/fee-management/class-sheet', '/admin/fee-management/day-book', '/admin/fee-management/class-summary', '/admin/fee-management/defaulters', '/admin/fee-management/online', '/fees/{student}']],
            ['fees.manage', ['/admin/fee-types', '/admin/fee-management/invoice', '/admin/fee-management/classes', '/admin/fee-management/challans', '/admin/fee-management/settings']],
            ['announcements.manage', ['/announcements/create']],
            ['users.manage', ['/admin/users', '/admin/users/create']],
            ['settings.manage', ['/admin/institution', '/admin/campuses', '/admin/ai-usage']],
        ];
    }

    /** One permission opens its own pages, shows them in the menu, and opens nothing else. */
    #[DataProvider('officePages')]
    public function test_a_permission_opens_only_its_own_pages(string $permission, array $urls): void
    {
        $this->signInWith([$permission]);
        $student = Student::first()->id;

        foreach (self::officePages() as [$other, $otherUrls]) {
            foreach ($otherUrls as $url) {
                $this->get(str_replace('{student}', $student, $url))->assertStatus($other === $permission ? 200 : 403);
            }
        }
        $this->get('/admin/roles')->assertForbidden();

        $menu = $this->get('/dashboard')->assertOk();
        preg_match_all('#href="([^"]+/(?:admin/|announcements/|class-attendance)[^"]*)"#', $menu->getContent(), $links);
        foreach (array_unique($links[1]) as $link) {
            $this->get($link)->assertOk();
        }
    }

    public function test_an_admin_makes_a_role_and_gives_it_to_someone(): void
    {
        $admin = $this->signIn('admin');
        $this->submitForm('/admin/roles', route('admin.roles.store'), ['name' => 'Accountant', 'permissions' => ['fees.view']])->assertSessionHasErrors('name');
        $this->submitForm('/admin/roles', route('admin.roles.store'), ['name' => 'Admin', 'permissions' => ['fees.view']])->assertSessionHasErrors('name');
        $this->submitForm('/admin/roles', route('admin.roles.store'), ['name' => 'Cashier', 'permissions' => ['fees.manage']])->assertSessionHasNoErrors();
        $role = Role::where('name', 'Cashier')->sole();
        $this->assertEqualsCanonicalizing(['fees.manage', 'fees.view'], $role->permissions);

        $this->submitForm('/admin/users/create', route('admin.users.store'), [
            'name' => 'Umar', 'email' => 'umar@school.test', 'role_id' => $role->id, 'password' => 'chosen-pass', 'password_confirmation' => 'chosen-pass',
        ])->assertSessionHasNoErrors();
        $user = User::where('email', 'umar@school.test')->sole();

        $invoice = $this->invoiceFor(Student::first());
        $this->actingAs($user);
        $this->submitForm(route('fees.invoice', $invoice), route('admin.fees.payment.store', $invoice))->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->fresh()->status);

        // A change applies at once, and a role in use cannot be deleted.
        $this->actingAs($admin);
        $this->submitForm("/admin/roles/{$role->id}/edit", route('admin.roles.update', $role), ['permissions' => ['admissions.manage']])->assertSessionHasNoErrors();
        $this->delete(route('admin.roles.destroy', $role))->assertSessionHasErrors('role');
        $this->actingAs($user->fresh())->get('/admin/admissions')->assertOk();
    }

    public function test_a_school_role_never_passes_for_a_built_in_one(): void
    {
        $user = $this->signInWith(['fees.view']);
        $this->assertFalse($user->isAdmin());
        $this->assertTrue($user->isOfficeStaff());
        $this->get('/communications/announcements')->assertOk();
        $this->get('/fees')->assertRedirect(route('admin.fees'));

        $this->signIn('admin');
        $this->get('/admin/roles/' . Role::where('slug', 'admin')->value('id') . '/edit')->assertForbidden();
    }

    public function test_a_user_manager_cannot_gain_or_give_more_power(): void
    {
        $manager   = $this->signInWith(['users.manage']);
        $admin     = $this->user('admin');
        $principal = User::factory()->create(['institution_id' => $this->school(), 'role_id' => Role::where('name', 'Principal')->value('id')]);
        $new       = ['name' => 'X', 'email' => 'x@school.test', 'password' => 'chosen-pass', 'password_confirmation' => 'chosen-pass'];

        foreach ([$admin->role_id, $principal->role_id] as $roleId) {
            $this->post(route('admin.users.store'), $new + ['role_id' => $roleId])->assertSessionHasErrors('role_id');
        }
        foreach ([$admin, $principal, $manager] as $target) {
            $this->get(route('admin.users.edit', $target))->assertForbidden();
            $this->put(route('admin.users.update', $target), ['name' => 'X', 'email' => 'x@school.test', 'role_id' => $target->role_id])->assertForbidden();
        }
        foreach ([$admin, $principal] as $target) {
            $this->patch(route('admin.users.toggle', $target))->assertForbidden();
            $this->post(route('admin.users.invite', $target))->assertForbidden();
        }

        $teacher = $this->user('teacher');
        $this->submitForm(route('admin.users.edit', $teacher), route('admin.users.update', $teacher), ['phone' => '0300'])->assertSessionHasNoErrors();
        $this->put(route('admin.users.update', $teacher), ['name' => 'X', 'email' => $teacher->email, 'role_id' => $manager->role_id])->assertSessionHasErrors('role_id');
    }

    public function test_an_admin_cannot_change_their_own_role(): void
    {
        $admin = $this->signIn('admin');
        $this->submitForm(route('admin.users.edit', $admin), route('admin.users.update', $admin), ['name' => 'New name'])->assertSessionHasNoErrors();
        $this->put(route('admin.users.update', $admin), ['name' => 'X', 'email' => $admin->email, 'role_id' => Role::where('name', 'Accountant')->value('id')])
            ->assertSessionHasErrors('role_id');
        $this->assertTrue($admin->fresh()->isAdmin());
    }

    public function test_campus_staff_see_and_change_only_their_campus(): void
    {
        $gulshan   = $this->secondCampus();
        $theirs    = $this->studentAt($gulshan, 'Gulshan Child');
        $other     = Student::where('student_id', 'STU-DEMO-1')->sole();
        $mine      = $this->invoiceFor($theirs);
        $notMine   = $this->invoiceFor($other);
        $admission = Admission::create(['institution_id' => $this->school(), 'full_name' => 'Main Applicant', 'email' => 'm@a.test', 'status' => 'submitted']);
        $section   = ClassSection::first();
        $this->assertSame($gulshan->id, $mine->campus_id);

        $this->signInWith(['admissions.manage', 'academics.manage', 'students.view', 'fees.view', 'fees.manage', 'users.manage'], $gulshan);

        $this->get('/admin/fee-management')->assertSee('Gulshan Child')->assertDontSee('Hamza Ali');
        $this->get("/admin/fee-management?campus_id={$other->campus_id}")->assertDontSee('Hamza Ali');
        $this->get('/admin/fee-management/invoice')->assertSee('Gulshan Child')->assertDontSee('Hamza Ali');
        $this->get('/admin/users')->assertSee('Gulshan Child')->assertDontSee('Hamza Ali');
        $this->get('/admin/admissions')->assertDontSee('Main Applicant');
        $this->get('/admin/class-sections')->assertDontSee('7-A');
        $this->get('/admin/courses')->assertDontSee('7-A');

        $this->get(route('fees.invoice', $mine))->assertOk();
        foreach ([route('fees.invoice', $notMine), "/fees/{$other->id}", "/records/{$other->id}", route('admin.admissions.show', $admission),
            route('admin.class-sections.students', $section), route('admin.users.edit', $other->user)] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('admin.fees.payment.store', $notMine), ['amount' => 1, 'method' => 'cash', 'paid_at' => today()->toDateString()])->assertForbidden();
        $this->post(route('admin.fees.invoice.store'), ['student_ids' => [$other->id], 'fee_type_id' => FeeType::first()->id, 'amount' => 5, 'due_date' => today()->toDateString()])
            ->assertSessionHasErrors('student_ids.0');

        // People they add join their campus.
        $this->submitForm('/admin/users/create', route('admin.users.store'), [
            'name' => 'New Child', 'email' => 'child@school.test', 'role_id' => $this->user('student')->role_id, 'password' => 'chosen-pass', 'password_confirmation' => 'chosen-pass',
        ])->assertSessionHasNoErrors();
        $this->assertSame($gulshan->id, User::where('email', 'child@school.test')->sole()->student->campus_id);
    }

    public function test_the_admin_sets_up_a_second_campus(): void
    {
        $this->signIn('admin');
        $main = Campus::where('institution_id', $this->school())->sole();
        $this->submitForm('/admin/campuses', route('admin.campuses.store'), ['name' => $main->name])->assertSessionHasErrors('name');
        $this->submitForm('/admin/campuses', route('admin.campuses.store'), ['name' => 'Gulshan'])->assertSessionHasNoErrors();
        $this->submitForm('/admin/campuses', route('admin.campuses.update', $main), ['name' => 'Head Office'])->assertSessionHasNoErrors();
        $gulshan = Campus::where('name', 'Gulshan')->sole();

        $this->submitForm('/admin/class-sections', route('admin.class-sections.store'), [
            'name' => '7-G', 'campus_id' => $gulshan->id, 'grade_level_id' => GradeLevel::where('name', 'Class 7')->value('id'),
        ])->assertSessionHasNoErrors();
        $section = ClassSection::where('name', '7-G')->sole();
        $this->assertSame($gulshan->id, $section->campus_id);

        // A student moves: they leave the old section and can join one at the new campus only.
        $student = Student::first();
        $this->get(route('admin.class-sections.students', $section))->assertDontSee('Hamza Ali');
        $this->post(route('admin.class-sections.enroll', $section), ['student_ids' => [$student->id]])->assertSessionHasErrors('student_ids.0');
        $this->submitForm(route('admin.users.edit', $student->user), route('admin.users.update', $student->user), ['campus_id' => $gulshan->id])->assertSessionHasNoErrors();
        $this->assertCount(0, $student->courses()->get());
        $this->get(route('admin.class-sections.students', $section))->assertSee('Hamza Ali');

        // A teacher limited to the main campus cannot take a course at the other one.
        $teacher = $this->user('teacher');
        $this->submitForm(route('admin.users.edit', $teacher), route('admin.users.update', $teacher), ['campus_id' => $main->id])->assertSessionHasNoErrors();
        $course = ['class_section_id' => $section->id, 'subject_id' => Course::first()->subject_id, 'teacher_id' => $teacher->teacher->id];
        $this->submitForm('/admin/courses', route('admin.courses.store'), $course)->assertSessionHasErrors('teacher_id');
        $this->actingAs($teacher->fresh())->get("/records/{$student->id}")->assertForbidden();
    }

    public function test_applicants_choose_a_campus_and_enrol_there(): void
    {
        $gulshan = $this->secondCampus();
        $this->submitForm("/apply?institution={$this->school()}", route('admissions.step1'), ['institution_id' => $this->school(), 'full_name' => 'Zara', 'email' => 'zara@a.test']);
        $admission = Admission::sole();
        $input = ['grade_level_id' => GradeLevel::first()->id, 'guardian_name' => 'N', 'guardian_phone' => '0300'];
        $this->submitForm("/apply/{$admission->id}/step2", route('admissions.step2.post', $admission), $input + ['campus_id' => ''])->assertSessionHasErrors('campus_id');
        $this->submitForm("/apply/{$admission->id}/step2", route('admissions.step2.post', $admission), $input + ['campus_id' => $gulshan->id])->assertSessionHasNoErrors();

        $admission->update(['status' => 'accepted']);
        $this->signIn('admin');
        $this->post(route('admin.admissions.enroll', $admission));
        $this->assertSame($gulshan->id, User::where('email', 'zara@a.test')->sole()->student->campus_id);
    }
}
