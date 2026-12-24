<?php

namespace Tests\Feature;

use App\Ai\Answer;
use App\Ai\Provider;
use App\Models\AiRequest;
use App\Models\Course;
use App\Models\GradeLevel;
use App\Models\Question;
use App\Models\QuestionDraft;
use App\Models\SyllabusTopic;
use Tests\SchoolTestCase;

class AiQuestionsTest extends SchoolTestCase
{
    private array $bank;
    private SyllabusTopic $topic;

    protected function setUp(): void
    {
        parent::setUp();
        $course      = Course::first();
        $this->bank  = [$course->subject_id, $course->classSection->grade_level_id];
        $this->topic = SyllabusTopic::create(['subject_id' => $this->bank[0], 'grade_level_id' => $this->bank[1], 'chapter' => 'Numbers', 'title' => 'Primes', 'position' => 1]);
    }

    /** Stands in for the AI company, answers with these questions and remembers what it was sent. */
    private function provider(array $questions): object
    {
        $provider = new class($questions) implements Provider {
            public array $received = [];
            public array $schema = [];

            public function __construct(private array $questions)
            {
            }

            public function name(): string { return 'Test AI'; }

            public function isConnected(): bool { return true; }

            public function answer(string $instructions, string $material, array $schema, int $maxTokens): Answer
            {
                $this->received = json_decode($material, true);
                $this->schema   = $schema;

                return new Answer(['questions' => $this->questions], 'claude-opus-5-6', 1000, 1000);
            }
        };
        $this->app->instance(Provider::class, $provider);

        return $provider;
    }

    private function ask(array $input = [])
    {
        session()->forget(['errors', '_old_input']);

        return $this->submitForm(route('question-bank.drafts', $this->bank), route('question-bank.drafts.store', $this->bank), $input);
    }

    private function draft(array $more = []): QuestionDraft
    {
        return QuestionDraft::create($more + ['subject_id' => $this->bank[0], 'grade_level_id' => $this->bank[1], 'syllabus_topic_id' => $this->topic->id, 'text' => 'Which is prime?',
            'options' => ['4', '7', '9'], 'answers' => [1], 'explanation' => 'Only 1 and 7 divide 7.', 'difficulty' => 'hard', 'marks' => 2]);
    }

    private const PRIME = ['text' => 'Which is prime?', 'explanation' => 'Only 1 and 7 divide 7.', 'options' => ['4', '7', '9', '6'], 'right' => ['7']];

    public function test_drafts_wait_outside_the_bank(): void
    {
        Question::create(['subject_id' => $this->bank[0], 'grade_level_id' => $this->bank[1], 'syllabus_topic_id' => $this->topic->id, 'text' => 'Is 2 prime?', 'options' => ['Yes', 'No'], 'answers' => [0]]);
        $provider = $this->provider([self::PRIME]);
        $this->signIn('teacher');

        $this->ask(['syllabus_topic_id' => $this->topic->id, 'count' => 1, 'marks' => 2, 'difficulty' => 'hard', 'language' => 'Urdu', 'notes' => 'Small numbers'])
            ->assertRedirect(route('question-bank.drafts', $this->bank))->assertSessionHas('success', '1 draft(s) ready. Check each one before you approve it.');

        $draft = QuestionDraft::sole();
        $this->assertSame(['one', 'hard', 2.0, $this->topic->id, ['7']], [$draft->type, $draft->difficulty, $draft->marks, $draft->syllabus_topic_id, $draft->rightAnswers()]);
        $this->assertEqualsCanonicalizing(self::PRIME['options'], $draft->options);
        $this->assertSame(['Primes', 'Numbers', 'hard', 1, 'Urdu', 'Small numbers', ['Is 2 prime?']],
            array_map(fn ($key) => $provider->received[$key], ['topic', 'chapter', 'difficulty', 'number', 'language', 'teacher_notes', 'already_written']));
        $this->assertSame(1, Question::count());
        $this->get(route('question-bank.show', $this->bank))->assertSee('AI Drafts (1)')->assertDontSee('Which is prime?');
        $this->assertSame(['ai-questions', 'done'], array_values(AiRequest::sole()->only('feature', 'status')));

        $this->ask(['count' => 1]);
        $this->assertEqualsCanonicalizing(['Which is prime?', 'Is 2 prime?'], $provider->received['already_written']);
    }

    public function test_a_teacher_approves_changes_or_deletes_a_draft(): void
    {
        $teacher = $this->signIn('teacher');
        $page    = route('question-bank.drafts', $this->bank);

        $first = $this->draft();
        $this->get($page)->assertSee('Which is prime?')->assertSee('Only 1 and 7 divide 7.');
        $this->submitForm($page, route('question-bank.drafts.approve', [...$this->bank, $first]))->assertSessionHas('success');
        $question = Question::sole();
        $this->assertSame([['4', '7', '9'], [1], 'hard', 2.0, $this->topic->id, $teacher->id], array_values($question->only('options', 'answers', 'difficulty', 'marks', 'syllabus_topic_id', 'created_by')));
        $this->post(route('question-bank.drafts.approve', [...$this->bank, $first]))->assertNotFound();

        $second = $this->draft();
        $edit   = route('question-bank.drafts.edit', [...$this->bank, $second]);
        $save   = route('question-bank.drafts.update', [...$this->bank, $second]);
        $this->submitForm($edit, $save, ['text' => ''])->assertSessionHasErrors('text');
        session()->forget(['errors', '_old_input']);
        $this->submitForm($edit, $save, ['text' => 'Which of these is prime?', 'right' => [1]])->assertSessionHasNoErrors()->assertRedirect($page);
        $this->assertSame('Which of these is prime?', Question::latest('id')->value('text'));

        $third = $this->draft();
        $this->submitForm($page, route('question-bank.drafts.destroy', [...$this->bank, $third]))->assertSessionHas('success', 'Draft deleted.');
        $this->assertSame([2, 0], [Question::count(), QuestionDraft::count()]);
    }

    public function test_unusable_questions_are_left_out(): void
    {
        $this->signIn('teacher');
        $bad = [['text' => ' '] + self::PRIME, ['right' => ['8']] + self::PRIME, ['right' => []] + self::PRIME, ['right' => ['7', '9']] + self::PRIME,
            ['options' => ['7']] + self::PRIME, ['options' => ['1', '2', '3', '4', '5', '6', '7']] + self::PRIME, ['options' => ['7', str_repeat('x', 501)]] + self::PRIME];

        $this->provider([...$bad, self::PRIME, self::PRIME]);
        $this->ask()->assertSessionHas('success', '1 draft(s) ready, of 5 asked for. Check each one before you approve it.');
        $this->provider($bad);
        $this->ask()->assertSessionHas('error', 'The AI wrote nothing usable. Try again, or say more in the notes.');
        $this->assertSame(1, QuestionDraft::count());

        $provider = $this->provider([['text' => 'Smallest prime?', 'explanation' => '', 'accepted' => ['2', ' two ', '2']], ['text' => 'No answer', 'explanation' => '', 'accepted' => []]]);
        $this->ask(['type' => 'typed', 'count' => 2])->assertSessionHas('success');
        $this->assertSame(['typed', null, ['2', 'two'], null], array_values(QuestionDraft::latest('id')->first()->only('type', 'options', 'answers', 'explanation')));
        $this->assertSame(['text', 'explanation', 'accepted'], $provider->schema['properties']['questions']['items']['required']);

        $this->provider([['right' => ['7', '9']] + self::PRIME]);
        $this->ask(['type' => 'many', 'count' => 1])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing(['7', '9'], QuestionDraft::latest('id')->first()->rightAnswers());
    }

    public function test_bad_requests_and_strangers_are_refused(): void
    {
        $this->provider([self::PRIME]);
        $other = GradeLevel::create(['institution_id' => $this->user('admin')->institution_id, 'name' => 'Class 9', 'order' => 9]);
        $away  = SyllabusTopic::create(['subject_id' => $this->bank[0], 'grade_level_id' => $other->id, 'title' => 'Away', 'position' => 1]);
        $draft = $this->draft();

        $this->signIn('teacher');
        $good = ['type' => 'one', 'difficulty' => 'easy', 'language' => 'English', 'count' => 1, 'marks' => 1];
        foreach (['count' => 11, 'marks' => 0, 'language' => 'Klingon', 'type' => 'essay', 'difficulty' => 'x', 'syllabus_topic_id' => $away->id, 'notes' => str_repeat('a', 3001)] as $field => $value) {
            // The office has the same page, and the limit on presses is for each person.
            $this->signIn(in_array($field, ['count', 'marks', 'language'], true) ? 'teacher' : 'admin');
            $this->post(route('question-bank.drafts.store', $this->bank), [$field => $value] + $good)->assertSessionHasErrors($field);
        }
        $this->assertSame(0, AiRequest::count());

        $this->signIn('teacher');
        $this->get(route('question-bank.drafts', [$this->bank[0], $other]))->assertForbidden();
        $this->signIn('admin');
        $this->post(route('question-bank.drafts.approve', [$this->bank[0], $other->id, $draft]))->assertStatus(404);

        foreach (['student', 'parent'] as $role) {
            $this->signIn($role);
            $this->get(route('question-bank.drafts', $this->bank))->assertForbidden();
            $this->post(route('question-bank.drafts.store', $this->bank), $good)->assertForbidden();
            $this->post(route('question-bank.drafts.approve', [...$this->bank, $draft]))->assertForbidden();
        }

        $this->artisan('school:plan', ['code' => 'OEA', 'plan' => 'standard']);
        $this->signIn('teacher');
        $this->get(route('question-bank.show', $this->bank))->assertOk()->assertDontSee('AI Drafts')->assertDontSee('Write with AI');
        $this->get(route('question-bank.drafts', $this->bank))->assertForbidden();
        $this->assertSame(1, QuestionDraft::count());
    }

    public function test_the_page_says_when_ai_is_off(): void
    {
        $this->signIn('teacher');
        $this->get(route('question-bank.drafts', $this->bank))->assertOk()->assertSee('not switched on')->assertDontSee('Write Drafts');
    }
}
