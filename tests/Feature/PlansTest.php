<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Institution;
use App\Models\Student;
use Tests\SchoolTestCase;

class PlansTest extends SchoolTestCase
{
    public function test_homework_needs_the_standard_plan(): void
    {
        $course = Course::first();
        $pages  = ['teacher' => "/teacher/courses/{$course->id}/assignments", 'student' => '/student/assignments'];

        foreach (['basic' => false, 'standard' => true, 'premium' => true] as $plan => $included) {
            $this->artisan('school:plan', ['code' => 'OEA', 'plan' => $plan])->assertSuccessful();

            foreach ($pages as $role => $url) {
                $this->signIn($role);
                $this->get($url)->assertStatus($included ? 200 : 403);

                foreach (['/dashboard', $role === 'teacher' ? '/teacher/courses' : '/student/progress'] as $page) {
                    $response = $this->get($page)->assertOk();
                    if (!$included) {
                        $response->assertDontSee('/assignments"', false);
                    }
                }
            }
        }
        $this->signIn('student');
        $this->get('/dashboard')->assertSee('/student/assignments"', false);
    }

    public function test_a_school_cannot_change_its_own_plan(): void
    {
        $this->artisan('school:plan', ['code' => 'OEA', 'plan' => 'basic']);
        $this->signIn('admin');
        $this->get('/admin/institution')->assertSee('Basic plan');
        $this->put(route('admin.institution.update'), ['name' => 'X', 'code' => 'OEA', 'timezone' => 'Asia/Karachi', 'currency' => 'PKR', 'plan' => 'premium'])->assertSessionHasNoErrors();
        $this->assertSame('basic', Institution::first()->plan);
    }

    public function test_only_active_students_are_billed(): void
    {
        $school = Institution::first();
        $this->assertSame(1, $school->billableStudentCount());
        $this->artisan('school:list')->expectsTable(['Code', 'School', 'Plan', 'Billable students', 'AI this month'], [['OEA', 'OmniEdu Academy', 'Premium', 1, '$0.00 of $1.00']]);
        Student::first()->update(['status' => 'withdrawn']);
        $this->assertSame(0, $school->billableStudentCount());
    }

    public function test_new_schools_start_on_basic_and_wrong_input_is_refused(): void
    {
        $this->assertSame('basic', Institution::create(['name' => 'New', 'code' => 'NEW'])->fresh()->plan);
        $this->artisan('school:plan', ['code' => 'NEW', 'plan' => 'gold'])->assertFailed();
        $this->artisan('school:plan', ['code' => 'NOPE', 'plan' => 'basic'])->assertFailed();
    }
}
