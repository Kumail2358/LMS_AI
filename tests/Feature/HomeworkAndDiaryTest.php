<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Campus;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\DiaryEntry;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\MessageDelivery;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\SchoolTestCase;

class HomeworkAndDiaryTest extends SchoolTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // A Wednesday well inside the current term, whenever the tests run.
        Carbon::setTestNow(Semester::where('is_current', true)->sole()->start_date->addWeeks(6)->startOfWeek()->addDays(2)->setTime(16, 0));
    }

    private function homework(string $title, ?Carbon $due, array $more = []): Assignment
    {
        $course = Course::first();

        return Assignment::create(['course_id' => $course->id, 'teacher_id' => $course->teacher_id, 'title' => $title, 'due_date' => $due] + $more);
    }

    private function reminders(string $role): array
    {
        return Notification::where('user_id', $this->user($role)->id)->where('type', 'homework')->orderBy('id')->pluck('body')->all();
    }

    private function secondChild(): Student
    {
        $school = Institution::where('code', 'OEA')->first();
        $child  = Student::create(['user_id' => User::factory()->create(['name' => 'Sana Ali', 'institution_id' => $school->id])->id, 'institution_id' => $school->id, 'student_id' => 'S-2']);
        $this->user('parent')->guardian->students()->attach($child->id);

        return $child;
    }

    public function test_parents_see_what_is_to_do_and_how_past_work_went(): void
    {
        $this->homework('Fractions', now()->addDay());
        $this->homework('Missed work', now()->subDay());
        $this->homework('Notebook work', now()->subDay(), ['online_submission' => false]);
        $done = $this->homework('Decimals', now()->subDays(2));
        Submission::create(['assignment_id' => $done->id, 'student_id' => Student::first()->id, 'status' => 'graded', 'marks_obtained' => 88, 'feedback' => 'Neat work', 'submitted_at' => now()->subDays(3)]);
        $second = $this->secondChild();

        $this->signIn('parent');
        $this->get('/homework')->assertOk()->assertSeeInOrder(['To Do (2)', 'Overdue', 'Missed work', 'Pending', 'Fractions', 'Done and Past (2)', 'Notebook work', 'Decimals', 'Neat work', '88']);
        $this->get("/homework?student={$second->id}")->assertOk()->assertSee('Sana Ali: Homework')->assertDontSee('Fractions');

        // A child of someone else is never shown.
        $this->user('parent')->guardian->students()->detach($second->id);
        $this->get("/homework?student={$second->id}")->assertOk()->assertDontSee('Sana Ali');
        $this->signIn('student');
        $this->get('/homework')->assertForbidden();
    }

    public function test_notebook_work_is_not_handed_in_online(): void
    {
        $course = Course::first();
        $this->signIn('teacher');
        $input = ['title' => 'Page 12', 'due_date' => now()->addDay()->format('Y-m-d\TH:i')];
        $this->submitForm(route('teacher.assignments.create', $course), route('teacher.assignments.store', $course), $input)->assertSessionHasNoErrors();
        $assignment = Assignment::sole();
        $this->assertTrue($assignment->online_submission);
        $this->put(route('teacher.assignments.update', [$course, $assignment]), $input + ['type' => 'assignment', 'max_marks' => 10, 'passing_marks' => 5])->assertSessionHasNoErrors();
        $this->assertFalse($assignment->fresh()->online_submission);

        $this->signIn('student');
        $this->get('/student/assignments')->assertSee('Do this in your notebook')->assertDontSee(route('student.assignments.submit', $assignment));
        $this->post(route('student.assignments.submit', $assignment), ['content' => 'x'])->assertSessionHasErrors('assignment');
        $this->assertSame(0, Submission::count());
    }

    public function test_families_get_one_reminder_the_day_before(): void
    {
        $this->homework('Fractions', now()->addDay()->setTime(8, 0));
        $this->homework('Decimals', now()->addDay()->setTime(23, 0));
        $later = $this->homework('Later', now()->addDays(3));
        $this->homework('Old', now()->subHour());
        $done = $this->homework('Done', now()->addHours(5));
        Submission::create(['assignment_id' => $done->id, 'student_id' => Student::first()->id, 'status' => 'submitted', 'submitted_at' => now()]);
        Institution::first()->update(['alert_channels' => ['homework' => ['email']]]);

        $this->artisan('homework:remind')->expectsOutput('1 student(s) reminded.')->assertSuccessful();
        $this->artisan('homework:remind')->expectsOutput('0 student(s) reminded.');

        $day  = now()->addDay()->format('D d M');
        $text = "Hamza Ali has homework due soon. Mathematics: Fractions, due {$day}, 8:00 AM. Mathematics: Decimals, due {$day}, 11:00 PM.";
        $this->assertSame([$text], $this->reminders('parent'));
        $this->assertSame([$text], $this->reminders('student'));
        $this->assertSame(['homework', 'homework'], MessageDelivery::pluck('type')->all());

        // A new date brings a new reminder, and any other change does not.
        $later->update(['due_date' => now()->addHours(20)]);
        Assignment::where('title', 'Fractions')->first()->update(['description' => 'Page 4']);
        $this->artisan('homework:remind')->expectsOutput('1 student(s) reminded.');
        $this->assertStringContainsString('Later', $this->reminders('parent')[1]);
    }

    public function test_reminders_follow_the_plan_and_skip_students_who_left(): void
    {
        $this->homework('Fractions', now()->addDay());
        $this->artisan('school:plan', ['code' => 'OEA', 'plan' => 'basic']);
        $this->artisan('homework:remind')->expectsOutput('0 student(s) reminded.');
        $this->assertNull(Assignment::sole()->reminded_at);

        $this->artisan('school:plan', ['code' => 'OEA', 'plan' => 'standard']);
        Enrollment::query()->update(['status' => 'dropped']);
        $this->artisan('homework:remind')->expectsOutput('0 student(s) reminded.');
        $this->assertSame([], $this->reminders('parent'));
    }

    public function test_the_diary_goes_from_teacher_to_family_and_office(): void
    {
        [$maths, $science] = Course::orderBy('id')->get()->all();
        $write = fn (array $input) => $this->submitForm('/diary', route('diary.save'), $input);

        $this->signIn('teacher');
        $write(["entries[{$maths->id}][classwork]" => 'Adding fractions', "entries[{$maths->id}][homework]" => 'Page 12, questions 1 to 5'])->assertSessionHasNoErrors();
        $entry = DiaryEntry::sole();
        $this->assertSame([$maths->id, today()->toDateString(), $this->user('teacher')->id], [$entry->course_id, $entry->date->toDateString(), $entry->written_by]);

        foreach (['student', 'parent'] as $role) {
            $this->signIn($role);
            $this->get('/diary')->assertOk()->assertSeeInOrder(['Mathematics', 'Bilal Ahmed', 'Adding fractions', 'Page 12, questions 1 to 5']);
            $this->get('/diary?date=' . today()->subWeek()->toDateString())->assertOk()->assertDontSee('Adding fractions')->assertSee('Next Week');
            $this->post('/diary', ['date' => today()->toDateString(), 'entries' => [$maths->id => ['classwork' => 'x']]])->assertForbidden();
        }
        $this->signIn('admin');
        $this->get('/diary')->assertOk()->assertSee('(1 of 2)')->assertSeeInOrder(['Mathematics', 'Adding fractions', 'Science', 'Not written']);

        // Changing one subject and clearing the other.
        $this->signIn('teacher');
        $write(["entries[{$maths->id}][classwork]" => '', "entries[{$maths->id}][homework]" => ' ', "entries[{$science->id}][classwork]" => 'Plants'])->assertSessionHasNoErrors();
        $this->assertSame([[$science->id, 'Plants', null]], DiaryEntry::get()->map(fn ($e) => [$e->course_id, $e->classwork, $e->homework])->all());
        $write(["entries[{$science->id}][classwork]" => 'Animals'])->assertSessionHasNoErrors();
        $this->assertSame('Animals', DiaryEntry::sole()->classwork);
    }

    public function test_teachers_write_only_for_their_courses_and_real_days(): void
    {
        $course = Course::first();
        $this->signIn('teacher');
        $post = fn (string $date, string $text = 'x') => $this->post('/diary', ['date' => $date, 'entries' => [$course->id => ['classwork' => $text]]]);

        $post(today()->addDay()->toDateString())->assertSessionHasErrors('date');
        $post($course->semester->start_date->copy()->subDay()->toDateString())->assertSessionHasErrors('date');
        $post(today()->toDateString(), str_repeat('a', 2001))->assertSessionHasErrors();
        $post(today()->subDay()->toDateString())->assertSessionHasNoErrors();
        $this->assertSame(1, DiaryEntry::count());

        $other = User::factory()->create(['institution_id' => $this->user('teacher')->institution_id, 'role_id' => $this->user('teacher')->role_id]);
        $this->actingAs($other);
        $post(today()->toDateString());
        $this->assertSame(1, DiaryEntry::count());
        $this->get('/diary')->assertOk()->assertSee('No courses assigned');
    }

    public function test_the_office_sees_only_its_own_campus_and_only_with_permission(): void
    {
        $section = ClassSection::first();
        $campus  = Campus::create(['institution_id' => $section->institution_id, 'name' => 'Gulshan']);
        $staff   = fn (string $role) => User::factory()->create(['institution_id' => $section->institution_id, 'campus_id' => $campus->id, 'role_id' => Role::where('institution_id', $section->institution_id)->where('name', $role)->value('id')]);

        $this->actingAs($staff('Principal'))->get("/diary?section={$section->id}")->assertOk()->assertDontSee('7-A');
        $this->actingAs($staff('Accountant'))->get('/diary')->assertForbidden();
    }

    public function test_the_plan_decides(): void
    {
        $this->artisan('school:plan', ['code' => 'OEA', 'plan' => 'basic']);
        foreach (['parent' => ['/homework', '/diary'], 'teacher' => ['/diary'], 'student' => ['/diary'], 'admin' => ['/diary']] as $role => $pages) {
            $this->signIn($role);
            $dashboard = $this->get('/dashboard')->assertOk();
            foreach ($pages as $page) {
                $this->get($page)->assertForbidden();
                $dashboard->assertDontSee("{$page}\"", false);
            }
        }
    }
}
