<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\Institution;
use App\Models\Lesson;
use App\Models\Period;
use App\Models\Semester;
use App\Models\Teacher;
use App\Models\User;
use Tests\SchoolTestCase;

class TimetableTest extends SchoolTestCase
{
    private Course $course;
    private Period $first;
    private Period $second;

    protected function setUp(): void
    {
        parent::setUp();
        $semester     = Semester::currentFor($this->user('admin')->institution_id);
        $this->course = Course::where('semester_id', $semester->id)->with('classSection')->firstOrFail();
        $this->first  = $this->period('Period 1', '08:00', '08:40');
        $this->second = $this->period('Period 2', '08:40', '09:20');
    }

    private function period(string $name, string $from, string $to, ?Campus $campus = null): Period
    {
        return Period::create(['campus_id' => $campus->id ?? $this->course->classSection->campus_id, 'name' => $name, 'starts_at' => $from, 'ends_at' => $to]);
    }

    /** Another class with one course, by the same teacher unless one is given. */
    private function otherClass(?Teacher $teacher = null, ?Campus $campus = null): Course
    {
        $section = $this->course->classSection->replicate()->fill(['name' => '7-Z', 'campus_id' => $campus->id ?? $this->course->classSection->campus_id]);
        $section->save();

        return Course::create(['subject_id' => $this->course->subject_id, 'class_section_id' => $section->id, 'semester_id' => $this->course->semester_id,
            'teacher_id' => $teacher->id ?? $this->course->teacher_id]);
    }

    private function newTeacher(): Teacher
    {
        $user = User::factory()->create(['institution_id' => $this->user('admin')->institution_id, 'role_id' => $this->user('teacher')->role_id]);

        return Teacher::create(['user_id' => $user->id, 'institution_id' => $user->institution_id, 'employee_id' => "T-{$user->id}"]);
    }

    private function book(Course $course, Period $period, int $day = 1, ?string $room = null)
    {
        return $this->submitForm(route('admin.timetable', ['section' => $course->class_section_id]), route('admin.timetable.update', $course->class_section_id),
            ["week[{$day}][{$period->id}][course_id]" => $course->id, "week[{$day}][{$period->id}][room]" => $room]);
    }

    public function test_a_teacher_or_room_cannot_be_in_two_places_at_once(): void
    {
        $this->signIn('admin');
        $this->book($this->course, $this->first, 1, 'Lab')->assertSessionHasNoErrors();
        $this->book($this->course, $this->first, 1, 'Lab')->assertSessionHasNoErrors();
        $this->assertSame(1, Lesson::count());

        $same = $this->otherClass();
        $this->book($same, $this->first)->assertSessionHasErrors('week');
        $this->assertStringContainsString('Monday, Period 1: Bilal Ahmed is teaching', session('errors')->first('week'));
        $this->assertSame(1, Lesson::count());
        session()->forget('_old_input');
        $this->book($same, $this->second)->assertSessionHasNoErrors();

        $other = $this->otherClass($this->newTeacher());
        $this->book($other, $this->first, 1, ' lab')->assertSessionHasErrors('week');
        $this->assertStringContainsString('is taken by', session('errors')->first('week'));
        session()->forget('_old_input');
        $this->book($other, $this->first, 2, 'Lab')->assertSessionHasNoErrors();
        $this->assertSame(3, Lesson::count());
    }

    public function test_campuses_with_different_bell_times_still_share_teachers_but_not_rooms(): void
    {
        $this->signIn('admin');
        $campus = Campus::create(['institution_id' => $this->user('admin')->institution_id, 'name' => 'Gulshan']);
        $there  = $this->period('Period 1', '08:30', '09:10', $campus);
        $this->book($this->course, $this->first, 1, 'Room 1');

        $this->book($this->otherClass(null, $campus), $there)->assertSessionHasErrors('week');
        session()->forget('_old_input');
        $this->book($this->otherClass($this->newTeacher(), $campus), $there, 1, 'Room 1')->assertSessionHasNoErrors();
    }

    public function test_changing_periods_cannot_cause_a_clash(): void
    {
        $this->signIn('admin');
        $page = route('admin.timetable.periods');
        $add  = ['name' => 'Break', 'starts_at' => '09:10', 'ends_at' => '09:40', 'is_break' => 1];
        $this->submitForm($page, route('admin.timetable.periods.store'), $add)->assertSessionHasErrors('starts_at');
        $this->submitForm($page, route('admin.timetable.periods.store'), ['starts_at' => '09:20'] + $add)->assertSessionHasNoErrors();
        $this->assertTrue(Period::where('name', 'Break')->sole()->is_break);

        $campus = Campus::create(['institution_id' => $this->user('admin')->institution_id, 'name' => 'Gulshan']);
        $there  = $this->period('Late', '10:00', '10:40', $campus);
        $this->book($this->course, $this->first);
        $this->book($this->otherClass(null, $campus), $there)->assertSessionHasNoErrors();
        $move = fn (string $from, string $to) => $this->submitForm($page, route('admin.timetable.periods.update', $there), ['starts_at' => $from, 'ends_at' => $to]);
        $move('08:10', '08:50')->assertSessionHasErrors('week');
        $this->assertSame('10:00', $there->fresh()->starts_at);
        $move('11:00', '11:40')->assertSessionHasNoErrors();

        $this->from($page)->delete(route('admin.timetable.periods.destroy', $there))->assertSessionHasErrors('period');
        $this->delete(route('admin.timetable.periods.destroy', $this->second))->assertSessionHasNoErrors();
        $this->submitForm($page, route('admin.timetable.days'), ['days' => [2, 3]])->assertSessionHasErrors('days');
        $this->submitForm($page, route('admin.timetable.days'), ['days' => [1, 5]])->assertSessionHasNoErrors();
        $this->get(route('admin.timetable'))->assertSee('Friday')->assertDontSee('Tuesday');
    }

    public function test_everyone_sees_their_own_week(): void
    {
        $this->course->update(['room' => 'Hall 5']);
        $this->signIn('admin');
        $this->book($this->course, $this->first);
        $this->get(route('admin.timetable.teacher', $this->course->teacher_id))->assertOk()->assertSee('Hall 5');

        foreach (['teacher', 'student', 'parent'] as $role) {
            $this->signIn($role);
            $this->get(route('timetable'))->assertOk()->assertSee($this->course->subject->name)->assertSee('Hall 5')->assertSee('08:00');
            $this->get(route('admin.timetable'))->assertForbidden();
        }
        $this->actingAs($this->newTeacher()->user)->get(route('timetable'))->assertOk()->assertSee('No lessons');
    }

    public function test_a_builder_stays_inside_their_school_and_campus(): void
    {
        $admin  = $this->signIn('admin');
        $campus = Campus::create(['institution_id' => $admin->institution_id, 'name' => 'Gulshan']);
        $week   = ['week' => [1 => [$this->first->id => ['course_id' => $this->course->id]]]];
        $admin->update(['campus_id' => $campus->id]);
        $this->put(route('admin.timetable.update', $this->course->class_section_id), $week)->assertForbidden();
        $this->put(route('admin.timetable.periods.update', $this->first), ['name' => 'x', 'starts_at' => '08:00', 'ends_at' => '09:00'])->assertForbidden();
        $this->delete(route('admin.timetable.periods.destroy', $this->first))->assertForbidden();

        $admin->update(['campus_id' => null]);
        $foreign = $this->period('Theirs', '08:00', '09:00', $campus);
        $this->put(route('admin.timetable.update', $this->course->class_section_id), ['week' => [1 => [$foreign->id => ['course_id' => $this->course->id]]]])->assertSessionHasErrors('week');

        $other = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $user  = User::factory()->create(['institution_id' => $other->id, 'role_id' => $admin->role_id]);
        $this->actingAs($user)->get(route('admin.timetable.teacher', $this->course->teacher_id))->assertForbidden();
        $this->put(route('admin.timetable.update', $this->course->class_section_id), $week)->assertForbidden();
        $this->assertSame(0, Lesson::count());
    }
}
