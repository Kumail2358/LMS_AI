<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\DisciplinaryRecord;
use App\Models\Event;
use App\Models\ExtracurricularActivity;
use App\Models\Message;
use App\Models\Student;
use App\Models\Submission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\SchoolTestCase;

class FormsTest extends SchoolTestCase
{
    public function test_homework_goes_from_teacher_to_student_and_back(): void
    {
        Storage::fake('public');
        $course = Course::first();

        $this->signIn('teacher');
        $this->submitForm(route('teacher.assignments.create', $course), route('teacher.assignments.store', $course), [
            'title' => 'Essay', 'due_date' => now()->addDay()->format('Y-m-d\TH:i'), 'max_marks' => 20, 'passing_marks' => 10,
        ])->assertSessionHasNoErrors();
        $assignment = Assignment::sole();
        $this->submitForm(route('teacher.assignments.edit', [$course, $assignment]), route('teacher.assignments.update', [$course, $assignment]), [
            'title' => 'Long essay',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Long essay', $assignment->fresh()->title);

        $this->signIn('student');
        $submit = fn (array $input) => $this->submitForm('/student/assignments', route('student.assignments.submit', $assignment), $input);
        $submit([])->assertSessionHasErrors('content');
        $submit(['attachment' => UploadedFile::fake()->create('page.html', 1, 'text/html')])->assertSessionHasErrors('attachment');
        $submit(['attachment' => UploadedFile::fake()->create('essay.pdf', 5, 'application/pdf')])->assertSessionHasNoErrors();
        $submission = Submission::sole();
        Storage::disk('public')->assertExists($submission->attachment);

        $this->signIn('teacher');
        $this->submitForm(route('teacher.submissions', [$course, $assignment]), route('teacher.submissions.grade', [$course, $assignment, $submission]), [
            'marks_obtained' => 17, 'feedback' => 'Well argued',
        ])->assertSessionHasNoErrors();

        $this->signIn('student');
        $this->get('/student/assignments')->assertSee('Well argued');
        $this->post(route('student.assignments.submit', $assignment), ['content' => 'again'])->assertSessionHasErrors('assignment');
    }

    public function test_late_work_follows_the_assignment_setting(): void
    {
        $course = Course::first();
        $late   = Assignment::create(['course_id' => $course->id, 'teacher_id' => $course->teacher_id, 'title' => 'Late', 'due_date' => now()->subHour()]);

        $this->signIn('student');
        $this->post(route('student.assignments.submit', $late), ['content' => 'x'])->assertSessionHasErrors('assignment');
        $late->update(['allow_late_submission' => true]);
        $this->submitForm('/student/assignments', route('student.assignments.submit', $late), ['content' => 'x'])->assertSessionHasNoErrors();
        $this->assertTrue(Submission::sole()->is_late);
    }

    public function test_announcements_reach_their_audience_only(): void
    {
        $this->signIn('admin');
        $this->submitForm('/announcements/create', route('announcements.store'), [
            'title' => 'Parents evening', 'body' => 'Friday', 'audience' => 'parents',
        ])->assertSessionHasNoErrors();
        $announcement = Announcement::sole();
        $this->submitForm(route('announcements.edit', $announcement), route('announcements.update', $announcement), ['body' => 'Saturday'])->assertSessionHasNoErrors();

        foreach (['admin' => true, 'parent' => true, 'student' => false, 'teacher' => false] as $role => $sees) {
            $this->signIn($role);
            $list = $this->get('/communications/announcements?priority=all');
            $sees ? $list->assertSee('Parents evening') : $list->assertDontSee('Parents evening');
            $this->get(route('communications.announcements.show', $announcement))->assertStatus($sees ? 200 : 403);
        }

        $this->delete(route('announcements.delete', $announcement))->assertForbidden();
        $this->signIn('admin');
        $this->submitForm(route('communications.announcements.show', $announcement), route('announcements.delete', $announcement));
        $this->assertModelMissing($announcement);
    }

    public function test_events_reach_their_audience(): void
    {
        $this->signIn('teacher');
        $this->submitForm('/communications/calendar', route('events.store'), [
            'title' => 'Sports day', 'starts_at' => now()->addDay()->format('Y-m-d\TH:i'), 'ends_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'audience' => 'parents',
        ])->assertSessionHasNoErrors();
        $this->assertSame('parents', Event::sole()->audience);

        $this->signIn('parent');
        $this->get('/communications/calendar')->assertSee('Sports day');
    }

    public function test_messages_can_be_sent_and_answered(): void
    {
        $teacher = $this->user('teacher');
        $this->signIn('parent');
        $this->submitForm('/communications/compose', route('communications.message.send'), [
            'receiver_id' => $teacher->id, 'subject' => 'Homework', 'body' => 'A question',
        ])->assertSessionHasNoErrors();
        $message = Message::sole();

        $this->signIn('teacher');
        $this->submitForm(route('communications.inbox.show', $message), route('communications.message.send'), ['body' => 'An answer'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('messages', ['parent_message_id' => $message->id, 'receiver_id' => $this->user('parent')->id]);
    }

    public function test_staff_add_to_a_student_record(): void
    {
        $student = Student::first();
        $this->signIn('teacher');
        $this->submitForm(route('records.show', $student), route('records.admin.disciplinary.store', $student), ['description' => 'Shown note'])->assertSessionHasNoErrors();
        $this->post(route('records.admin.disciplinary.store', $student), ['type' => 'warning', 'description' => 'Private note', 'incident_date' => today()->toDateString()]);
        $this->submitForm(route('records.show', $student), route('records.admin.extracurricular.store', $student), ['activity_name' => 'Debating'])->assertSessionHasNoErrors();
        $this->assertSame([2, 1], [DisciplinaryRecord::count(), ExtracurricularActivity::count()]);

        $this->signIn('parent');
        foreach ([route('records.show', $student), route('records.print', $student)] as $url) {
            $this->get($url)->assertSee('Shown note')->assertDontSee('Private note')->assertSee('Debating');
        }
    }

    public function test_settings_profile_and_password_forms_save(): void
    {
        $this->signIn('admin');
        $this->submitForm('/admin/institution', route('admin.institution.update'), ['name' => 'Renamed'])->assertSessionHasNoErrors();
        $this->submitForm('/profile', route('profile.update'), ['email' => 'boss@omniedu.edu'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'boss@omniedu.edu']);
        $this->submitForm('/profile', route('profile.password'), [
            'current_password' => 'password', 'password' => 'fresh-pass', 'password_confirmation' => 'fresh-pass',
        ])->assertSessionHasNoErrors();
    }

    public function test_section_enrolment_respects_capacity_and_new_courses(): void
    {
        $section = ClassSection::first();
        $student = Student::first();
        $page    = "/admin/class-sections/{$section->id}/students";
        $this->signIn('admin');

        $this->submitForm($page, route('admin.class-sections.remove', [$section, $student]));
        $this->assertCount(0, $student->courses()->get());

        $section->update(['capacity' => 0]);
        $this->submitForm($page, route('admin.class-sections.enroll', $section), ['student_ids' => [$student->id]])->assertSessionHasErrors('student_ids');
        $section->update(['capacity' => 5]);
        $this->submitForm($page, route('admin.class-sections.enroll', $section), ['student_ids' => [$student->id]])->assertSessionHasNoErrors();
        $this->assertCount(2, $student->courses()->get());

        $this->submitForm('/admin/subjects', route('admin.subjects.store'), ['name' => 'Urdu']);
        $this->submitForm('/admin/courses', route('admin.courses.store'), [
            'subject_id' => \App\Models\Subject::where('name', 'Urdu')->value('id'), 'class_section_id' => $section->id, 'teacher_id' => \App\Models\Teacher::first()->id,
        ])->assertSessionHasNoErrors();
        $this->assertCount(3, $student->courses()->get());
    }
}
