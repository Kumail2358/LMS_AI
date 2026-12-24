<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\ClassSection;
use App\Models\DailyAttendance;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\SchoolTestCase;

class ClassRegisterTest extends SchoolTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // A day inside the demo year, whenever the tests run.
        Carbon::setTestNow(ClassSection::first()->academicYear->start_date->addMonths(2)->setTime(9, 0));
    }

    private function mark(string $status, array $input = [], ?string $date = null)
    {
        $section = ClassSection::first();
        $student = Student::first();

        return $this->submitForm(route('attendance.register', ['section' => $section, 'date' => $date]), route('attendance.save', $section),
            ["status[{$student->id}]" => $status] + $input);
    }

    private function alerts(): array
    {
        return Notification::where('user_id', $this->user('parent')->id)->where('type', 'attendance')->orderBy('id')->pluck('title')->all();
    }

    public function test_parents_hear_about_an_absence_once_and_about_a_correction(): void
    {
        $this->signIn('teacher');
        $student = Student::first();

        $this->mark('absent', ["remarks[{$student->id}]" => 'No call'])->assertSessionHas('success', fn ($text) => str_contains($text, 'Parents of 1 absent'));
        $this->mark('absent');
        $this->assertSame(['Absent from school'], $this->alerts());
        $record = DailyAttendance::sole();
        $this->assertSame(['absent', 'No call'], [$record->status, $record->remarks]);

        $this->mark('late')->assertSessionHasNoErrors();
        $this->assertSame(['Absent from school', 'Attendance corrected'], $this->alerts());
        $this->assertSame('late', DailyAttendance::sole()->status);

        $this->signIn('parent');
        $this->get('/communications/notifications')->assertOk()->assertSee('was marked absent today');
        $this->get("/records/{$student->id}")->assertOk()->assertSee('Daily Attendance This Year')->assertSee('100%')->assertSee('No call');
        $this->signIn('student');
        $this->get('/student/attendance')->assertOk()->assertSee('1 late');
    }

    public function test_old_days_can_be_filled_in_without_alerts_but_not_days_outside_the_year(): void
    {
        $this->signIn('teacher');
        $this->mark('absent', [], today()->subDays(3)->toDateString())->assertSessionHasNoErrors();
        $this->assertSame([], $this->alerts());
        $this->assertSame(today()->subDays(3)->toDateString(), DailyAttendance::sole()->date->toDateString());

        $this->mark('absent', ['date' => today()->addDay()->toDateString()])->assertSessionHasErrors('date');
        $this->mark('absent', ['date' => ClassSection::first()->academicYear->start_date->subDay()->toDateString()])->assertSessionHasErrors('date');
        $this->mark('asleep')->assertSessionHasErrors();
        $this->assertSame(1, DailyAttendance::count());
    }

    public function test_only_the_class_teacher_and_permitted_staff_reach_a_register(): void
    {
        $section = ClassSection::first();
        $url     = route('attendance.register', $section);

        foreach (['student', 'parent'] as $role) {
            $this->signIn($role);
            $this->get($url)->assertForbidden();
            $this->get(route('attendance'))->assertForbidden();
        }

        $this->signIn('teacher');
        $section->update(['class_teacher_id' => null]);
        $this->get($url)->assertForbidden();
        $this->post(route('attendance.save', $section), ['date' => today()->toDateString(), 'status' => [1 => 'absent']])->assertForbidden();

        // Staff limited to another campus, and staff of another school.
        $campus = Campus::create(['institution_id' => $section->institution_id, 'name' => 'Gulshan']);
        $other  = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        foreach ([[$section->institution_id, $campus->id], [$other->id, null]] as [$school, $campusId]) {
            $principal = Role::where('institution_id', $school)->where('name', 'Principal')->sole();
            $this->assertTrue($principal->grants('attendance.manage'));
            $this->actingAs(User::factory()->create(['institution_id' => $school, 'role_id' => $principal->id, 'campus_id' => $campusId]));
            $this->get($url)->assertForbidden();
            $this->get(route('attendance'))->assertOk()->assertDontSee($url);
        }
    }

    public function test_students_from_another_class_are_ignored_and_leavers_stay_in_the_month(): void
    {
        $this->signIn('admin');
        $section  = ClassSection::first();
        $student  = Student::first();
        $stranger = Student::create(['user_id' => User::factory()->create(['institution_id' => $section->institution_id])->id, 'institution_id' => $section->institution_id, 'student_id' => 'S-9']);

        $this->mark('absent');
        $this->post(route('attendance.save', $section), ['date' => today()->toDateString(), 'status' => [$stranger->id => 'absent']]);
        $this->assertSame([$student->id], DailyAttendance::pluck('student_id')->all());

        Enrollment::where('student_id', $student->id)->update(['status' => 'dropped']);
        $this->get(route('attendance.month', $section))->assertOk()->assertSee($student->user->name)->assertSee('0%');
        $this->get(route('attendance'))->assertOk()->assertSee('Edit');
        $this->get(route('attendance', ['date' => today()->subDay()->toDateString()]))->assertSee('Not marked');
    }
}
