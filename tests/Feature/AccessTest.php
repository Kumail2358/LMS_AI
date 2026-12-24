<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Announcement;
use App\Models\Course;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\User;
use Tests\SchoolTestCase;

class AccessTest extends SchoolTestCase
{
    private function studentIn(Institution $school): Student
    {
        $user = User::factory()->create(['institution_id' => $school->id, 'role_id' => $this->user('student')->role_id]);

        return Student::create(['user_id' => $user->id, 'institution_id' => $school->id, 'student_id' => "S-{$user->id}"]);
    }

    private function invoiceFor(Student $student): Invoice
    {
        $type = FeeType::firstOrCreate(['institution_id' => $student->institution_id, 'name' => 'Tuition Fee']);

        return Invoice::create(['institution_id' => $student->institution_id, 'student_id' => $student->id, 'fee_type_id' => $type->id,
            'amount' => 100, 'net_amount' => 100, 'due_date' => today()]);
    }

    public function test_only_the_office_can_record_a_payment(): void
    {
        $invoice = $this->invoiceFor(Student::where('student_id', 'STU-DEMO-1')->first());
        $payment = ['amount' => 100, 'method' => 'cash', 'paid_at' => today()->toDateString()];

        foreach (['parent', 'student', 'teacher'] as $role) {
            $this->signIn($role);
            $this->post(route('admin.fees.payment.store', $invoice), $payment)->assertForbidden();
            $this->post("/fees/invoice/{$invoice->id}/pay", $payment)->assertNotFound();
        }
        $this->assertSame('pending', $invoice->fresh()->status);
        $this->assertFalse($invoice->isOverdue(), 'A fee is not late on the day it is due.');
    }

    public function test_families_and_teachers_cannot_see_other_students_fees_or_records(): void
    {
        $other   = $this->studentIn($this->user('admin')->institution);
        $invoice = $this->invoiceFor($other);

        foreach (['student', 'parent'] as $role) {
            $this->signIn($role);
            $this->get("/fees/{$other->id}")->assertForbidden();
            $this->get("/fees/invoice/{$invoice->id}")->assertForbidden();
            $this->get("/records/{$other->id}")->assertForbidden();
            $this->post("/records/{$other->id}/extracurricular", ['activity_name' => 'x', 'category' => 'x', 'start_date' => '2026-01-01'])->assertForbidden();
        }

        $this->signIn('teacher');
        $this->get("/fees/{$other->id}")->assertForbidden();
    }

    public function test_schools_cannot_reach_each_other(): void
    {
        $school    = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $student   = $this->studentIn($school);
        $invoice   = $this->invoiceFor($student);
        $grade     = GradeLevel::create(['institution_id' => $school->id, 'name' => 'Theirs']);
        $admission = Admission::create(['institution_id' => $school->id, 'full_name' => 'A', 'email' => 'a@b.test', 'status' => 'accepted']);
        $notice    = Announcement::create(['institution_id' => $school->id, 'created_by' => $student->user_id, 'title' => 'T', 'body' => 'B', 'published_at' => now()]);

        $this->signIn('admin');
        foreach (["/fees/{$student->id}", "/fees/invoice/{$invoice->id}", "/records/{$student->id}", "/admin/admissions/{$admission->id}",
            "/communications/announcements/{$notice->id}", "/announcements/{$notice->id}/edit"] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('admin.admissions.enroll', $admission))->assertForbidden();
        $this->post(route('admin.users.invite', $student->user))->assertForbidden();
        $this->post(route('admin.class-sections.store'), ['name' => 'x', 'capacity' => 5, 'grade_level_id' => $grade->id, 'academic_year_id' => 1])->assertSessionHasErrors('grade_level_id');
        $this->post(route('communications.message.send'), ['receiver_id' => $student->user_id, 'body' => 'x'])->assertSessionHasErrors('receiver_id');
    }

    public function test_an_application_opens_only_in_the_browser_that_started_it(): void
    {
        $admission = Admission::create(['institution_id' => $this->user('admin')->institution_id, 'full_name' => 'A', 'email' => 'a@b.test']);

        foreach (['step2', 'step3', 'submitted'] as $page) {
            $this->get("/apply/{$admission->id}/{$page}")->assertNotFound();
        }
        $this->post("/apply/{$admission->id}/step2", [])->assertNotFound();
    }

    public function test_teachers_only_mark_students_who_take_the_course(): void
    {
        $outsider = $this->studentIn($this->user('admin')->institution);
        $course   = Course::first();

        $this->signIn('teacher');
        $this->post(route('teacher.attendance.save', $course), ['date' => today()->toDateString(), 'attendance' => [$outsider->id => 'present']]);
        $this->post(route('teacher.grades.save', $course), ['grades' => [$outsider->id => 90]]);

        $this->assertDatabaseCount('attendance', 0);
        $this->assertDatabaseCount('grades', 0);
    }

    public function test_an_admin_cannot_lock_themselves_out(): void
    {
        $admin = $this->signIn('admin');
        $this->patch(route('admin.users.toggle', $admin))->assertStatus(422);
        $this->assertTrue($admin->fresh()->is_active);
    }
}
