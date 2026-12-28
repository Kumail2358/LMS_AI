<?php

namespace Tests\Feature;

use App\Ai\Answer;
use App\Ai\Provider;
use App\Models\AiRequest;
use App\Models\Course;
use App\Models\GradeLevel;
use App\Models\LessonPlan;
use App\Models\SyllabusTopic;
use Tests\SchoolTestCase;

class AiLessonsTest extends SchoolTestCase
{
    private const LESSON = [
        'goals' => ['Add fractions', ' '], 'materials' => ['Paper'], 'homework' => 'Exercise 3',
        'steps' => [['title' => 'Warm up', 'minutes' => 10, 'text' => 'Ask what a half is.'], ['title' => '', 'minutes' => 5, 'text' => ' '], ['title' => 'Practise', 'minutes' => 30, 'text' => 'Work in pairs.']],
        'slides' => [['title' => 'Same bottom number', 'points' => ['1/4 + 2/4 = 3/4', ''], 'notes' => 'Draw it.'], ['title' => 'Your turn', 'points' => ['2/5 + 1/5'], 'notes' => ''], ['title' => 'Extra', 'points' => ['Too many'], 'notes' => '']],
    ];

    private Course $course;
    private array $class;
    private SyllabusTopic $topic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->course = Course::first();
        $this->class  = [$this->course->subject_id, $this->course->classSection->grade_level_id];
        foreach (['Fractions', 'Adding fractions', 'Decimals'] as $index => $title) {
            $topics[] = SyllabusTopic::create(['subject_id' => $this->class[0], 'grade_level_id' => $this->class[1], 'chapter' => 'Numbers', 'title' => $title, 'position' => $index + 1]);
        }
        $this->topic = $topics[1];
    }

    /** Stands in for the AI company and remembers what it was sent. */
    private function provider(array $lesson = self::LESSON): object
    {
        $provider = new class($lesson) implements Provider {
            public array $received = [];

            public function __construct(private array $lesson)
            {
            }

            public function name(): string { return 'Test AI'; }

            public function isConnected(): bool { return true; }

            public function answer(string $instructions, string $material, array $schema, int $maxTokens): Answer
            {
                $this->received = json_decode($material, true);

                return new Answer($this->lesson, 'claude-opus-5-6', 1000, 1000);
            }
        };
        $this->app->instance(Provider::class, $provider);

        return $provider;
    }

    private function ask(array $input = [])
    {
        session()->forget(['errors', '_old_input']);

        return $this->submitForm(route('lesson-plans', $this->class), route('lesson-plans.store', $this->class), $input);
    }

    private function lesson(): LessonPlan
    {
        return LessonPlan::create(['subject_id' => $this->class[0], 'grade_level_id' => $this->class[1], 'title' => 'Adding', 'minutes' => 40, 'content' => LessonPlan::tidy(self::LESSON)]);
    }

    public function test_a_lesson_is_written_checked_and_then_used(): void
    {
        $provider = $this->provider();
        $teacher  = $this->signIn('teacher');
        $this->get(route('teaching-plan.show', $this->course))->assertOk()->assertSee('Write lesson with AI');

        $this->ask(['syllabus_topic_id' => $this->topic->id, 'slides' => 2, 'notes' => 'Use cricket'])->assertSessionHas('success');
        $lesson = LessonPlan::sole();
        $page   = [...$this->class, $lesson];
        $this->assertSame(['Numbers', 'Adding fractions', ['Fractions'], 40, 2, 'Use cricket'],
            array_map(fn ($key) => $provider->received[$key], ['chapter', 'topic', 'taught_before', 'minutes', 'slides', 'teacher_notes']));
        $this->assertSame([['Add fractions'], ['Warm up', 'Practise'], ['Same bottom number', 'Your turn'], ['1/4 + 2/4 = 3/4']],
            [$lesson->content['goals'], array_column($lesson->content['steps'], 'title'), array_column($lesson->content['slides'], 'title'), $lesson->content['slides'][0]['points']]);
        $this->assertSame('ai-lessons', AiRequest::sole()->feature);

        // Not before a teacher has read it.
        foreach (['print', 'slides'] as $use) {
            $this->get(route("lesson-plans.{$use}", $page))->assertRedirect(route('lesson-plans.edit', $page))->assertSessionHas('error');
        }
        $this->get(route('lesson-plans', $this->class))->assertSee('Check it first')->assertDontSee('Show slides');

        $this->submitForm(route('lesson-plans.edit', $page), route('lesson-plans.update', $page), [
            'title' => 'Adding <b>fractions</b>', 'goals' => "One\n\n Two ", 'steps[1][title]' => '', 'steps[1][text]' => '', 'steps[2][title]' => 'My own', 'steps[2][minutes]' => 30, 'slides[1][title]' => '', 'slides[1][points]' => '',
        ])->assertSessionHasNoErrors()->assertRedirect(route('lesson-plans.edit', $page));
        $lesson->refresh();
        $this->assertSame([['One', 'Two'], ['Warm up', 'My own'], 40, 1, $teacher->id], [$lesson->content['goals'], array_column($lesson->content['steps'], 'title'), $lesson->stepMinutes(), count($lesson->content['slides']), $lesson->checked_by]);

        $this->get(route('lesson-plans.print', $page))->assertOk()->assertSee('Adding <b>fractions</b>')->assertSee('My own')->assertSee('Draw it.');
        $this->get(route('lesson-plans.slides', $page))->assertOk()->assertSee('1/4 + 2/4 = 3/4')->assertDontSee('Draw it.');

        $this->delete(route('lesson-plans.destroy', $page))->assertRedirect(route('lesson-plans', $this->class));
        $this->assertSame(0, LessonPlan::count());
    }

    public function test_own_topics_no_slides_and_unusable_answers(): void
    {
        $this->signIn('teacher');
        $provider = $this->provider();
        $this->ask(['topic' => 'کسور', 'slides' => 0, 'language' => 'Urdu'])->assertSessionHas('success');
        $this->assertSame(['کسور', [], 'Urdu'], [$provider->received['topic'], $provider->received['taught_before'], $provider->received['language']]);
        $lesson = LessonPlan::sole();
        $this->assertSame([[], null, 'کسور'], [$lesson->content['slides'], $lesson->syllabus_topic_id, $lesson->title]);
        $this->get(route('lesson-plans.edit', [...$this->class, $lesson]))->assertOk();
        $lesson->update(['checked_at' => now()]);
        $this->get(route('lesson-plans.slides', [...$this->class, $lesson]))->assertOk()->assertSee('No slides');

        foreach (['steps', 'slides'] as $missing) {
            $this->provider([$missing => []] + self::LESSON);
            $this->ask(['topic' => 'Fractions', 'notes' => 'Keep this'])->assertSessionHas('error', 'The AI wrote no usable lesson. Try again, or say more in the notes.');
            $this->get(route('lesson-plans', $this->class))->assertSee('Keep this');
        }
        $this->assertSame(1, LessonPlan::count());
    }

    public function test_bad_requests_and_strangers_are_refused(): void
    {
        $this->provider();
        $lesson = $this->lesson();
        $page   = [...$this->class, $lesson];
        $good   = ['topic' => 'Fractions', 'minutes' => 40, 'slides' => 5, 'language' => 'English'];

        foreach (['teacher' => ['syllabus_topic_id' => 99999, 'minutes' => 5, 'slides' => 11], 'admin' => ['language' => 'Klingon', 'notes' => str_repeat('a', 3001)]] as $role => $bad) {
            $this->signIn($role);
            foreach ($bad as $field => $value) {
                $this->post(route('lesson-plans.store', $this->class), [$field => $value] + $good)->assertSessionHasErrors($field);
            }
        }
        $this->post(route('lesson-plans.store', $this->class), ['topic' => ''] + $good)->assertSessionHasErrors(['syllabus_topic_id' => 'Choose a topic, or write your own.']);
        $this->put(route('lesson-plans.update', $page), ['title' => 'A', 'minutes' => 40, 'steps' => array_fill(0, 13, ['title' => 'x'])])->assertSessionHasErrors('steps');
        $this->assertSame([0, null], [AiRequest::count(), $lesson->fresh()->checked_at]);

        $other = GradeLevel::create(['institution_id' => $this->user('admin')->institution_id, 'name' => 'Class 9', 'order' => 9]);
        $this->get(route('lesson-plans.edit', [$this->class[0], $other, $lesson]))->assertNotFound();
        $this->signIn('teacher');
        $this->get(route('lesson-plans', [$this->class[0], $other]))->assertForbidden();

        foreach (['student', 'parent'] as $role) {
            $this->signIn($role);
            $this->post(route('lesson-plans.store', $this->class), $good)->assertForbidden();
            foreach (['edit', 'print', 'slides'] as $use) {
                $this->get(route("lesson-plans.{$use}", $page))->assertForbidden();
            }
            $this->delete(route('lesson-plans.destroy', $page))->assertForbidden();
        }

        $this->artisan('school:plan', ['code' => 'OEA', 'plan' => 'standard']);
        $this->signIn('teacher');
        $this->get(route('teaching-plan.show', $this->course))->assertOk()->assertDontSee('with AI')->assertDontSee('AI Lessons');
        $this->get(route('lesson-plans', $this->class))->assertForbidden();
    }

    public function test_the_page_says_when_ai_is_off(): void
    {
        $this->signIn('teacher');
        $this->get(route('lesson-plans', $this->class))->assertOk()->assertSee('not switched on')->assertDontSee('Write Lesson');
    }
}
