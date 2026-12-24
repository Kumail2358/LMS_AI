<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\CoveredTopic;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\SyllabusTopic;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Support\Carbon;
use Tests\SchoolTestCase;

class TeachingPlanTest extends SchoolTestCase
{
    private Course $course;
    private string $syllabusPage;

    protected function setUp(): void
    {
        parent::setUp();
        // A Wednesday well inside the current term, whenever the tests run.
        Carbon::setTestNow(Semester::where('is_current', true)->sole()->start_date->addWeeks(6)->startOfWeek()->addDays(2)->setTime(10, 0));
        $this->course       = Course::first();
        $this->syllabusPage = route('teaching-plan.syllabus', [$this->course->subject_id, $this->course->classSection->grade_level_id]);
    }

    private function saveSyllabus(array $input)
    {
        return $this->submitForm($this->syllabusPage, $this->syllabusPage, $input);
    }

    /** @return int[] ids of three topics, in order */
    private function topics(): array
    {
        return collect(['Fractions', 'Decimals', 'Percentages'])->map(fn ($title, $index) => SyllabusTopic::create([
            'subject_id' => $this->course->subject_id, 'grade_level_id' => $this->course->classSection->grade_level_id, 'title' => $title, 'position' => $index + 1,
        ])->id)->all();
    }

    private function savePlan(array $input, ?Carbon $week = null)
    {
        return $this->submitForm(route('teaching-plan.show', array_filter(['course' => $this->course, 'week' => $week?->toDateString()])), route('teaching-plan.update', $this->course), $input);
    }

    public function test_a_teacher_builds_and_reorders_the_syllabus(): void
    {
        $titles = fn () => SyllabusTopic::orderBy('position')->pluck('title')->all();
        $this->signIn('teacher');
        $this->saveSyllabus(['new_chapter' => 'Numbers', 'new_topics' => "Fractions\r\n\r\n  Decimals \nPercentages"])->assertSessionHasNoErrors();
        $this->assertSame(['Fractions', 'Decimals', 'Percentages'], $titles());
        $this->assertSame(['Numbers'], SyllabusTopic::distinct()->pluck('chapter')->all());

        [$first, $second, $third] = SyllabusTopic::orderBy('position')->pluck('id')->all();
        $this->saveSyllabus(["topics[{$third}][position]" => 0, "topics[{$first}][title]" => 'Simple fractions', "topics[{$second}][remove]" => 1, 'new_topics' => 'Ratio'])->assertSessionHasNoErrors();
        $this->assertSame(['Percentages', 'Simple fractions', 'Ratio'], $titles());
        $this->assertSame([1, 2, 3], SyllabusTopic::orderBy('position')->pluck('position')->all());

        // One bad line, or removing a taught topic, changes nothing.
        $this->saveSyllabus(['new_topics' => "Good\n" . str_repeat('a', 256)])->assertSessionHasErrors('new_topics');
        $this->saveSyllabus(['new_topics' => implode("\n", range(1, 198))])->assertSessionHasErrors('new_topics');
        CoveredTopic::create(['class_section_id' => $this->course->class_section_id, 'syllabus_topic_id' => $third, 'covered_on' => today()]);
        $this->put($this->syllabusPage, ['topics' => [
            $first => ['position' => 1, 'title' => 'Changed'],
            $third => ['position' => 2, 'title' => 'Percentages', 'remove' => 1],
        ]])->assertSessionHasErrors('topics');
        $this->assertSame(['Percentages', 'Simple fractions', 'Ratio'], $titles());
    }

    public function test_a_week_is_planned_taught_and_followed_by_the_office(): void
    {
        [$fractions, $decimals, $percentages] = $this->topics();
        $lastWeek = today()->subWeek()->startOfWeek();

        $this->signIn('teacher');
        $this->savePlan(['planned' => [$fractions, $decimals], 'covered' => [$fractions], 'notes' => 'Bring paper strips'], $lastWeek)->assertSessionHasNoErrors();
        $this->savePlan(['planned' => [$percentages]])->assertSessionHasNoErrors();
        $this->assertSame([$lastWeek->toDateString(), today()->startOfWeek()->toDateString()], WeeklyPlan::orderBy('week')->get()->map(fn ($plan) => $plan->week->toDateString())->all());
        // Marked while filling in last week, so it was taught by that Sunday.
        $this->assertSame($lastWeek->copy()->addDays(6)->toDateString(), CoveredTopic::sole()->covered_on->toDateString());

        $this->get('/teaching-plan')->assertOk()->assertSee('1 of 3 topics covered (33%)')->assertSee('1 planned topic(s) not covered in time');
        $this->get(route('teaching-plan.show', $this->course))->assertSee('Not covered in time')->assertSee('Planned for ' . $lastWeek->format('d M'));
        $this->get('/diary')->assertSee('Planned this week: Percentages');

        $this->signIn('admin');
        $this->get('/teaching-plan')->assertSee('1 of 3 topics covered');
        $this->get(route('teaching-plan.show', ['course' => $this->course, 'week' => $lastWeek->toDateString()]))->assertOk()->assertSee('Bring paper strips')->assertDontSee('Save Plan');
        $this->put(route('teaching-plan.update', $this->course), ['week' => today()->toDateString()])->assertForbidden();

        // Covered topics keep their date, and unticking or clearing removes.
        $this->signIn('teacher');
        $this->savePlan(['covered' => [$fractions, $decimals]])->assertSessionHasNoErrors();
        $this->assertSame([$lastWeek->copy()->addDays(6)->toDateString(), today()->toDateString()], CoveredTopic::orderBy('syllabus_topic_id')->get()->map(fn ($row) => $row->covered_on->toDateString())->all());
        $this->get('/teaching-plan')->assertDontSee('not covered in time')->assertSee('This week is planned');
        $this->savePlan(['planned' => [], 'covered' => []]);
        $this->put(route('teaching-plan.update', $this->course), ['week' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame([0, 1], [CoveredTopic::count(), WeeklyPlan::count()]);
    }

    public function test_plans_stay_inside_the_term_and_the_syllabus(): void
    {
        $this->topics();
        $stray = SyllabusTopic::create(['subject_id' => Subject::where('name', 'Science')->value('id'), 'grade_level_id' => $this->course->classSection->grade_level_id, 'title' => 'Plants', 'position' => 1]);
        $term  = $this->course->semester;

        $this->signIn('teacher');
        $this->put(route('teaching-plan.update', $this->course), ['week' => $term->end_date->copy()->addMonths(3)->toDateString(), 'notes' => 'x', 'planned' => [$stray->id], 'covered' => [$stray->id]])->assertSessionHasNoErrors();
        $plan = WeeklyPlan::sole();
        $this->assertSame($term->end_date->copy()->startOfWeek()->toDateString(), $plan->week->toDateString());
        $this->assertSame([0, 0], [$plan->topics()->count(), CoveredTopic::count()]);
        $this->get(route('teaching-plan.show', ['course' => $this->course, 'week' => $plan->week->toDateString()]))->assertOk()->assertDontSee('Next Week')->assertDontSee('Plants');
    }

    public function test_only_the_right_people_get_in(): void
    {
        $this->topics();
        $plan = route('teaching-plan.show', $this->course);

        foreach (['student', 'parent'] as $role) {
            $this->signIn($role);
            foreach (['/teaching-plan', $plan, $this->syllabusPage] as $page) {
                $this->get($page)->assertForbidden();
            }
        }

        // A teacher sees no one else's course, and no syllabus they do not teach.
        $this->signIn('teacher');
        $this->get(route('teaching-plan.syllabus', [$this->course->subject_id, GradeLevel::where('name', 'Class 1')->value('id')]))->assertForbidden();
        $colleague = User::factory()->create(['institution_id' => $this->user('teacher')->institution_id, 'role_id' => $this->user('teacher')->role_id]);
        $this->actingAs($colleague);
        $this->get('/teaching-plan')->assertOk()->assertSee('No courses this term');
        $this->get($plan)->assertForbidden();
        $this->put($this->syllabusPage, ['new_topics' => 'x'])->assertForbidden();

        // Staff of another campus, and of another school.
        $section = ClassSection::first();
        $campus  = Campus::create(['institution_id' => $section->institution_id, 'name' => 'Gulshan']);
        $other   = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $other->forceFill(['plan' => 'premium'])->save();
        foreach ([[$section->institution_id, $campus->id, 200], [$other->id, null, 403]] as [$school, $campusId, $syllabus]) {
            $this->actingAs(User::factory()->create(['institution_id' => $school, 'campus_id' => $campusId, 'role_id' => Role::where('institution_id', $school)->where('name', 'Principal')->value('id')]));
            $this->get('/teaching-plan')->assertOk()->assertDontSee('Mathematics');
            $this->get($plan)->assertForbidden();
            $this->get($this->syllabusPage)->assertStatus($syllabus);
        }

        $this->artisan('school:plan', ['code' => 'OEA', 'plan' => 'basic']);
        $this->signIn('teacher');
        $this->get('/teaching-plan')->assertForbidden();
        $this->get('/dashboard')->assertDontSee('/teaching-plan"', false);
    }
}
