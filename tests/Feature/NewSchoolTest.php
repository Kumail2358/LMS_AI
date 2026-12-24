<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Attendance;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\Department;
use App\Models\FeeType;
use App\Models\Grade;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\SchoolTestCase;

class NewSchoolTest extends SchoolTestCase
{
    /** A brand new school gets from empty to its first paid fee using only the screens. */
    public function test_a_new_school_can_be_run_entirely_from_the_screens(): void
    {
        Notification::fake();
        Storage::fake('local');

        $school = Institution::create(['name' => 'New School', 'code' => 'NEW'])->refresh();
        $this->assertSame(['PKR', 'Asia/Karachi'], [$school->currency, $school->timezone]);
        $admin = User::factory()->create(['institution_id' => $school->id, 'role_id' => Role::where('slug', 'admin')->value('id')]);
        $this->actingAs($admin);

        // Academic set-up
        $this->submitForm('/admin/academic-years', route('admin.academic-years.store'), [
            'name' => '2026-27', 'start_date' => '2026-04-01', 'end_date' => '2027-03-31', 'is_current' => 1,
        ])->assertSessionHasNoErrors();
        $this->submitForm('/admin/academic-years', route('admin.semesters.store'), [
            'name' => 'Second Term', 'term' => 'second', 'start_date' => '2026-10-01', 'end_date' => '2027-03-31', 'is_current' => 1,
        ])->assertSessionHasNoErrors();
        $this->submitForm('/admin/grade-levels', route('admin.grade-levels.store'), ['name' => 'Class 5'])->assertSessionHasNoErrors();
        $this->submitForm('/admin/departments', route('admin.departments.store'), ['name' => 'Arts'])->assertSessionHasNoErrors();
        $grade      = GradeLevel::where('institution_id', $school->id)->sole();
        $department = Department::where('institution_id', $school->id)->sole();
        $this->submitForm('/admin/subjects', route('admin.subjects.store'), ['name' => 'Urdu', 'department_id' => $department->id])->assertSessionHasNoErrors();
        $this->submitForm('/admin/class-sections', route('admin.class-sections.store'), ['name' => '5-A', 'grade_level_id' => $grade->id])->assertSessionHasNoErrors();
        $this->submitForm('/admin/fee-types', route('admin.fee-types.store'), ['name' => 'Tuition', 'default_amount' => 3000])->assertSessionHasNoErrors();

        // A teacher with a typed password, and the course they teach
        $this->submitForm('/admin/users/create', route('admin.users.store'), [
            'name' => 'Sana', 'email' => 'sana@new.test', 'role_id' => Role::where('slug', 'teacher')->value('id'),
            'password' => 'chosen-pass-1', 'password_confirmation' => 'chosen-pass-1', 'department_id' => $department->id,
        ])->assertSessionHasNoErrors();
        $section = ClassSection::where('institution_id', $school->id)->sole();
        $this->submitForm('/admin/courses', route('admin.courses.store'), [
            'subject_id'       => Subject::where('institution_id', $school->id)->sole()->id,
            'class_section_id' => $section->id,
            'teacher_id'       => Teacher::where('institution_id', $school->id)->sole()->id,
        ])->assertSessionHasNoErrors();
        $course = Course::where('class_section_id', $section->id)->sole();
        $this->post('/logout');

        // A family applies
        $this->submitForm("/apply?institution={$school->id}", route('admissions.step1'), [
            'full_name' => 'Zara Noor', 'email' => 'zara@new.test',
        ])->assertSessionHasNoErrors();
        $admission = Admission::sole();
        $this->submitForm("/apply/{$admission->id}/step2", route('admissions.step2.post', $admission), [
            'grade_level_id' => $grade->id, 'guardian_name' => 'Noor Khan', 'guardian_phone' => '03001234567', 'guardian_email' => 'noor@new.test',
        ])->assertSessionHasNoErrors();
        $this->submitForm("/apply/{$admission->id}/step3", route('admissions.step3.post', $admission), [
            'documents[birth_certificate]' => UploadedFile::fake()->create('birth.pdf', 20, 'application/pdf'), 'agree_terms' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admissions.submitted', $admission));
        $this->get(route('admissions.submitted', $admission))->assertOk()->assertSee($admission->application_number);

        // The school accepts and enrols
        $this->actingAs($admin);
        $page = "/admin/admissions/{$admission->id}";
        $this->get('/admin/admissions')->assertSee('Zara Noor');
        $this->get(route('admin.admissions.document', [$admission, $admission->documents()->sole()]))->assertDownload('birth.pdf');
        $this->submitForm($page, route('admin.admissions.status', $admission), ['status' => 'accepted'])->assertSessionHasNoErrors();
        $this->submitForm($page, route('admin.admissions.enroll', $admission))->assertSessionHas('success');
        $student = Student::where('institution_id', $school->id)->sole();
        $parent  = User::where('email', 'noor@new.test')->sole();
        $this->assertTrue($parent->guardian->students->contains($student));
        Notification::assertSentTo([$student->user, $parent], AccountInvitation::class);
        $this->submitForm("/admin/class-sections/{$section->id}/students", route('admin.class-sections.enroll', $section), [
            'student_ids' => [$student->id],
        ])->assertSessionHasNoErrors();

        // The teacher signs in with the typed password, marks attendance and enters marks
        $this->post('/logout');
        $this->submitForm('/login', route('login.post'), [
            'institution_id' => $school->id, 'email' => 'sana@new.test', 'password' => 'chosen-pass-1',
        ])->assertRedirect('/dashboard');
        $this->submitForm(route('teacher.attendance', $course), route('teacher.attendance.save', $course), [
            "attendance[{$student->id}]" => 'absent',
        ])->assertSessionHasNoErrors();
        $this->submitForm(route('teacher.attendance', $course), route('teacher.attendance.save', $course))->assertSessionHasNoErrors();
        $this->assertSame('absent', Attendance::sole()->status, 'Re-saving the page must keep what was marked.');
        $this->submitForm(route('teacher.grades', $course), route('teacher.grades.save', $course), ["grades[{$student->id}]" => 76])->assertSessionHasNoErrors();
        $this->assertSame('B+', Grade::sole()->letter_grade);

        // The office bills the family and records the money
        $this->actingAs($admin);
        $this->submitForm('/admin/fee-management/invoice', route('admin.fees.invoice.store'), [
            'student_ids' => [$student->id], 'fee_type_id' => FeeType::where('institution_id', $school->id)->sole()->id,
            'amount' => 3000, 'discount' => 500, 'due_date' => today()->addWeek()->toDateString(),
        ])->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $pay = fn (array $input) => $this->submitForm(route('fees.invoice', $invoice), route('admin.fees.payment.store', $invoice), $input);
        $pay(['amount' => 1000])->assertSessionHasNoErrors();
        $this->assertSame('partial', $invoice->fresh()->status);
        $pay(['amount' => 1500.01])->assertSessionHasErrors('amount');
        $pay(['amount' => 1500])->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->fresh()->status);

        $this->actingAs($parent->fresh())->get('/fees')->assertOk()->assertSee('Rs. 2,500.00');
    }

    public function test_an_invited_user_chooses_a_password_and_signs_in(): void
    {
        Notification::fake();
        $this->signIn('admin');
        $this->submitForm('/admin/users/create', route('admin.users.store'), [
            'name' => 'Parent Two', 'email' => 'two@school.test', 'role_id' => Role::where('slug', 'parent')->value('id'),
            'student_ids' => [Student::first()->id],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $user = User::where('email', 'two@school.test')->sole();
        $this->assertCount(1, $user->guardian->students);
        $this->post('/logout');

        $url = null;
        Notification::assertSentTo($user, AccountInvitation::class, function ($n) use ($user, &$url) {
            $url = $n->toMail($user)->actionUrl;
            return true;
        });

        $this->travel(6)->days();
        $new = ['password' => 'my-own-pass', 'password_confirmation' => 'my-own-pass'];
        $this->submitForm($url, route('invitation.store'), $new)->assertRedirect('/login');
        $this->submitForm($url, route('invitation.store'), $new)->assertSessionHasErrors('email');

        $this->submitForm('/login', route('login.post'), [
            'institution_id' => $user->institution_id, 'email' => $user->email, 'password' => 'my-own-pass',
        ])->assertRedirect('/dashboard');
    }

    public function test_password_reset_works_and_does_not_reveal_accounts(): void
    {
        Notification::fake();
        $known   = $this->submitForm('/forgot-password', route('password.email'), ['email' => 'parent@omniedu.edu']);
        $message = session('status');
        $this->submitForm('/forgot-password', route('password.email'), ['email' => 'nobody@omniedu.edu'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', $message);

        $user = $this->user('parent');
        $token = null;
        Notification::assertSentTo($user, \Illuminate\Auth\Notifications\ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;
            return true;
        });
        $this->submitForm("/reset-password/{$token}?email={$user->email}", route('password.update'), [
            'password' => 'another-pass', 'password_confirmation' => 'another-pass',
        ])->assertRedirect('/login');
        $this->assertTrue(\Hash::check('another-pass', $user->fresh()->password));
    }
}
