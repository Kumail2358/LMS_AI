<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\MessageDelivery;
use App\Models\Notification;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\Role;
use App\Models\Semester;
use App\Models\SyllabusTopic;
use App\Models\User;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\SchoolTestCase;

class QuizzesTest extends SchoolTestCase
{
    private Course $course;
    private array $bank;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Semester::where('is_current', true)->sole()->start_date->addWeeks(6)->setTime(10, 0));
        $this->course = Course::first();
        $this->bank   = [$this->course->subject_id, $this->course->classSection->grade_level_id];
    }

    private function question(string $type = 'one', array $more = []): Question
    {
        return Question::create($more + ['subject_id' => $this->bank[0], 'grade_level_id' => $this->bank[1], 'type' => $type, 'text' => "Question {$type}", 'marks' => 2]
            + ($type === 'typed' ? ['answers' => ['Karachi']] : ['options' => ['Red', 'Green', 'Blue'], 'answers' => $type === 'one' ? [1] : [0, 2]]));
    }

    /** A published quiz with one question of each kind, open for an hour. */
    private function quiz(array $more = []): Quiz
    {
        $quiz = Quiz::create($more + ['course_id' => $this->course->id, 'title' => 'Colours', 'opens_at' => now(), 'closes_at' => now()->addHour(), 'minutes' => 10]);
        foreach (['one', 'many', 'typed'] as $index => $type) {
            $question = $this->question($type, ['explanation' => "Because {$type}"]);
            QuizQuestion::create($question->only('type', 'text', 'options', 'answers', 'explanation', 'marks') + ['quiz_id' => $quiz->id, 'question_id' => $question->id, 'position' => $index + 1]);
        }
        $quiz->forceFill(['published_at' => now()])->save();

        return $quiz;
    }

    private function start(Quiz $quiz): QuizAttempt
    {
        $this->signIn('student');
        $this->submitForm(route('quizzes.take', $quiz), route('quizzes.start', $quiz))->assertRedirect(route('quizzes.take', $quiz));

        return QuizAttempt::sole();
    }

    public function test_questions_of_every_kind_go_into_the_bank(): void
    {
        $topic = SyllabusTopic::create(['subject_id' => $this->bank[0], 'grade_level_id' => $this->bank[1], 'title' => 'Colours', 'position' => 1]);
        $save  = fn (array $input) => $this->submitForm(route('question-bank.create', $this->bank), route('question-bank.store', $this->bank), $input);

        $this->signIn('teacher');
        // An empty row in between does not move the right answer.
        $save(['text' => 'آسمان کا رنگ؟', 'options[0]' => 'Red', 'options[2]' => 'Blue', 'right' => [2], 'syllabus_topic_id' => $topic->id, 'difficulty' => 'easy'])
            ->assertSessionHasNoErrors()->assertRedirect(route('question-bank.create', [...$this->bank, 'syllabus_topic_id' => $topic->id]));
        $save(['type' => 'many', 'text' => 'Primes', 'options[0]' => '2', 'options[1]' => '4', 'options[2]' => '5', 'right' => [0, 2]])->assertSessionHasNoErrors();
        $save(['type' => 'typed', 'text' => 'Capital', 'accepted' => "Islamabad\n\n Islam Abad "])->assertSessionHasNoErrors();
        $this->assertSame([[['Red', 'Blue'], [1]], [['2', '4', '5'], [0, 2]], [null, ['Islamabad', 'Islam Abad']]], Question::orderBy('id')->get()->map(fn ($q) => [$q->options, $q->answers])->all());

        foreach ([
            'options'  => ['options[0]' => 'Red', 'right' => [0]],
            'right'    => ['options[0]' => 'Red', 'options[1]' => 'Blue', 'right' => [0, 1]],
            'accepted' => ['type' => 'typed'],
        ] as $field => $input) {
            $save(['text' => 'Bad'] + $input)->assertSessionHasErrors($field);
            session()->forget(['errors', '_old_input']);
        }
        $save(['text' => 'Bad', 'options[0]' => 'Red', 'options[1]' => 'Blue'])->assertSessionHasErrors('right');
        session()->forget(['errors', '_old_input']);
        $save(['text' => 'Bad', 'options[0]' => 'Red', 'options[1]' => 'Blue', 'right' => [0, 4], 'type' => 'many'])->assertSessionHasErrors('right');
        $this->assertSame(3, Question::count());

        $this->get(route('question-bank.show', [...$this->bank, 'topic' => $topic->id]))->assertOk()->assertSee('آسمان')->assertDontSee('Primes');
        $this->get(route('question-bank.show', [...$this->bank, 'search' => 'Prim']))->assertSee('Primes')->assertDontSee('Capital');
        $this->get('/question-bank')->assertSee('3 question(s)');

        $primes = Question::where('text', 'Primes')->sole();
        $this->submitForm(route('question-bank.edit', [...$this->bank, $primes]), route('question-bank.update', [...$this->bank, $primes]), ['text' => 'Prime numbers'])->assertSessionHasNoErrors();
        $this->assertSame(['Prime numbers', [0, 2], 'many'], array_values($primes->fresh()->only('text', 'answers', 'type')));
    }

    public function test_a_teacher_builds_and_publishes_a_quiz(): void
    {
        $first  = $this->question('one');
        $second = $this->question('typed');
        $this->signIn('teacher');
        $times = ['opens_at' => now()->addDay()->format('Y-m-d\TH:i'), 'closes_at' => now()->addDays(2)->format('Y-m-d\TH:i')];
        $this->submitForm('/quizzes/new', route('quizzes.store'), ['title' => 'Test', 'course_id' => $this->course->id, 'minutes' => 20, 'closes_at' => $times['opens_at']] + $times)->assertSessionHasErrors('closes_at');
        $this->submitForm('/quizzes/new', route('quizzes.store'), ['title' => 'Test', 'course_id' => $this->course->id, 'minutes' => 20] + $times)->assertSessionHasNoErrors();
        $quiz = Quiz::sole();
        $page = route('quizzes.show', $quiz);

        $this->submitForm($page, route('quizzes.publish', $quiz))->assertSessionHasErrors('quiz');
        $this->submitForm($page, route('quizzes.questions.add', $quiz), ['questions' => [$first->id, $second->id]])->assertSessionHasNoErrors();
        $this->post(route('quizzes.questions.add', $quiz), ['questions' => [$first->id]])->assertSessionHasNoErrors();
        [$a, $b] = $quiz->questions()->pluck('id')->all();
        $this->submitForm($page, route('quizzes.questions.update', $quiz), ["questions[{$b}][position]" => 0, "questions[{$b}][marks]" => 5])->assertSessionHasNoErrors();
        $this->assertSame([[$b, 5.0], [$a, 2.0]], $quiz->questions()->get()->map(fn ($q) => [$q->id, $q->marks])->all());

        // Changing the bank leaves the quiz alone.
        $first->update(['text' => 'Changed']);
        $second->delete();
        $this->assertSame(['Question typed', 'Question one'], $quiz->questions()->pluck('text')->all());

        $this->signIn('student');
        $this->get('/quizzes')->assertDontSee('Test');
        $this->get(route('quizzes.take', $quiz))->assertForbidden();

        $this->signIn('teacher');
        $this->submitForm($page, route('quizzes.publish', $quiz))->assertSessionHasNoErrors();
        $this->post(route('quizzes.publish', $quiz));
        $this->assertEqualsCanonicalizing([$this->user('parent')->id, $this->user('student')->id], Notification::where('type', 'quiz')->pluck('user_id')->all());
        $this->assertSame(0, MessageDelivery::count());
        $this->put(route('quizzes.questions.update', $quiz), ['questions' => [$a => ['position' => 1, 'marks' => 1, 'remove' => 1], $b => ['position' => 1, 'marks' => 1, 'remove' => 1]]])->assertSessionHasErrors('quiz');

        $this->signIn('student');
        $this->get('/quizzes')->assertSee('Not open yet');
        $this->get(route('quizzes.take', $quiz))->assertOk()->assertSee('This quiz opens on')->assertDontSee('Question one');
        $this->post(route('quizzes.start', $quiz))->assertSessionHasErrors('quiz');
        $this->assertSame(0, QuizAttempt::count());
    }

    public function test_a_quiz_is_taken_and_marked(): void
    {
        $quiz    = $this->quiz();
        $attempt = $this->start($quiz);
        [$one, $many, $typed] = $quiz->questions()->pluck('id')->all();
        $this->assertSame(now()->addMinutes(10)->toDateTimeString(), $attempt->ends_at->toDateTimeString());

        $this->get(route('quizzes.take', $quiz))->assertOk()->assertSee('Question many')->assertDontSee('Karachi')->assertDontSee('Because');
        $this->travel(5)->minutes();
        $this->post(route('quizzes.save', $quiz), ['answers' => [$one => '1', $many => ['0'], $typed => 'Lahore', 999 => 'x']])->assertNoContent();
        $this->post(route('quizzes.start', $quiz)); // pressing Start again changes nothing
        $this->assertSame([$one => 1, $many => [0], $typed => 'Lahore'], $attempt->fresh()->answers);

        $this->submitForm(route('quizzes.take', $quiz), route('quizzes.finish', $quiz), ["answers[{$many}]" => [2, 0], "answers[{$typed}]" => '  karachi '])->assertRedirect(route('quiz-attempts.show', $attempt));
        $attempt->refresh();
        $this->assertSame([6.0, [$one => 2, $many => 2, $typed => 2]], [$attempt->score, $attempt->marks]);

        // Nothing changes afterwards, and the answers wait for the closing time.
        $this->post(route('quizzes.save', $quiz), ['answers' => [$one => 0]])->assertStatus(409);
        $this->post(route('quizzes.finish', $quiz), ['answers' => [$one => 0]]);
        $this->assertSame(6.0, $attempt->fresh()->score);
        $this->get(route('quizzes.take', $quiz))->assertRedirect(route('quiz-attempts.show', $attempt));
        foreach (['student', 'parent'] as $role) {
            $this->signIn($role);
            $this->get('/quizzes')->assertOk()->assertSee('out of 6');
            $this->get(route('quiz-attempts.show', $attempt))->assertOk()->assertSee('(100%)')->assertDontSee('Because')->assertDontSee('Save Marks');
        }
        $this->travel(2)->hours();
        $this->get(route('quiz-attempts.show', $attempt))->assertSee('Because typed')->assertSee('Red, Blue');
    }

    public function test_time_runs_out_with_the_saved_answers(): void
    {
        $quiz    = $this->quiz();
        $attempt = $this->start($quiz);
        $one     = $quiz->questions()->first()->id;
        $this->post(route('quizzes.save', $quiz), ['answers' => [$one => 1]]);

        // The page hands in at zero, and the answers may arrive a little later.
        $this->travel(10 * 60 + 20)->seconds();
        $this->post(route('quizzes.save', $quiz), ['answers' => [$one => 1, $quiz->questions()->get()[2]->id => 'KARACHI']])->assertNoContent();
        $this->travel(20)->seconds();
        $this->post(route('quizzes.save', $quiz), ['answers' => []])->assertStatus(409);

        // The student never came back, and the teacher sees the marked work.
        $this->signIn('teacher');
        $this->get(route('quizzes.show', $quiz))->assertOk()->assertSee('4 out of 6')->assertSee('1 of 1 handed in, average 67%');
        $this->assertSame($attempt->ends_at->toDateTimeString(), $attempt->fresh()->submitted_at->toDateTimeString());
    }

    public function test_the_clock_never_goes_past_the_closing_time(): void
    {
        $quiz = $this->quiz(['minutes' => 90]);
        $this->travel(50)->minutes();
        $this->assertSame($quiz->closes_at->toDateTimeString(), $this->start($quiz)->ends_at->toDateTimeString());
    }

    public function test_the_teacher_corrects_marks_and_allows_another_go(): void
    {
        $quiz    = $this->quiz();
        $attempt = $this->start($quiz);
        $typed   = $quiz->questions()->get()[2];
        $this->post(route('quizzes.finish', $quiz), ['answers' => [$typed->id => 'Karachii']]);
        $this->assertSame(0.0, $attempt->fresh()->score);

        $this->signIn('teacher');
        $page = route('quiz-attempts.show', $attempt);
        $this->submitForm($page, route('quiz-attempts.mark', $attempt), ["marks[{$typed->id}]" => 3])->assertSessionHasErrors();
        session()->forget(['errors', '_old_input']);
        $this->submitForm($page, route('quiz-attempts.mark', $attempt), ["marks[{$typed->id}]" => 1.5])->assertSessionHasNoErrors();
        $this->assertSame(1.5, $attempt->fresh()->score);

        // A quiz someone took keeps its questions.
        $this->post(route('quizzes.questions.add', $quiz), ['questions' => [$this->question()->id]])->assertSessionHasErrors('quiz');
        $this->delete(route('quizzes.destroy', $quiz))->assertSessionHasErrors('quiz');
        $this->assertSame([1, 3], [Quiz::count(), $quiz->questions()->count()]);

        $this->delete(route('quiz-attempts.destroy', $attempt))->assertRedirect(route('quizzes.show', $quiz));
        $this->start($quiz);
    }

    #[DataProvider('typedAnswers')]
    public function test_typed_answers(string $accepted, string $given, bool $isRight): void
    {
        $question = new QuizQuestion(['type' => 'typed', 'answers' => [$accepted], 'marks' => 1]);
        $this->assertSame($isRight ? 1.0 : 0.0, $question->marksFor($question->clean($given)));
    }

    public static function typedAnswers(): array
    {
        return [['Islamabad', ' islamABAD ', true], ['0.5', '.50', true], ['1,000', '1000', true], ['اسلام آباد', 'اسلام  آباد', true],
            ['12', '12 cm', false], ['cat', 'cats', false], ['0', '0', true], ['0', '', false]];
    }

    public function test_students_get_different_orders_and_each_keeps_theirs(): void
    {
        $quiz = $this->quiz();
        for ($i = 0; $i < 7; $i++) {
            QuizQuestion::create(['quiz_id' => $quiz->id, 'position' => 4 + $i, 'type' => 'one', 'text' => "Q{$i}", 'options' => ['a', 'b', 'c', 'd'], 'answers' => [0], 'marks' => 1]);
        }
        $order = function (int $id) use ($quiz) {
            $attempt = (new QuizAttempt())->forceFill(['id' => $id])->setRelation('quiz', $quiz->fresh('questions'));

            return $attempt->questions()->map(fn ($question) => [$question->id, array_keys($attempt->options($question))])->all();
        };
        $this->assertSame($order(1), $order(1));
        $this->assertNotSame($order(1), $order(2));
        $quiz->update(['shuffle' => false]);
        $this->assertSame($quiz->questions()->pluck('id')->all(), array_column($order(1), 0));
    }

    public function test_only_the_right_people_get_in(): void
    {
        $quiz    = $this->quiz();
        $attempt = $this->start($quiz);
        $this->post(route('quizzes.finish', $quiz));
        $result  = route('quiz-attempts.show', $attempt);
        $pages   = [route('quizzes.show', $quiz), $result, route('question-bank.show', $this->bank)];

        foreach (['student', 'parent'] as $role) {
            $this->signIn($role);
            foreach ([$pages[0], $pages[2], '/question-bank', '/quizzes/new'] as $page) {
                $this->get($page)->assertForbidden();
            }
            $this->put(route('quiz-attempts.mark', $attempt), ['marks' => []])->assertForbidden();
            $this->delete(route('quiz-attempts.destroy', $attempt))->assertForbidden();
        }

        // The office reads and does not change.
        $this->signIn('admin');
        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertDontSee('Save Marks');
        }
        $this->put(route('quizzes.update', $quiz), ['title' => 'x'])->assertForbidden();
        $this->post(route('quizzes.publish', $quiz))->assertForbidden();

        // Strangers: another teacher, student and parent of this school, another campus, another school.
        $school    = $this->course->classSection->institution;
        $campus    = Campus::create(['institution_id' => $school->id, 'name' => 'Gulshan']);
        $other     = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $other->forceFill(['plan' => 'premium'])->save();
        $principal = fn (Institution $of) => Role::where('institution_id', $of->id)->where('name', 'Principal')->value('id');
        $strangers = [
            [$school->id, $this->user('teacher')->role_id, null], [$school->id, $this->user('student')->role_id, null], [$school->id, $this->user('parent')->role_id, null],
            [$school->id, $principal($school), $campus->id], [$other->id, $principal($other), null],
        ];
        foreach ($strangers as [$institution, $role, $campusId]) {
            $this->actingAs(User::factory()->create(['institution_id' => $institution, 'role_id' => $role, 'campus_id' => $campusId]));
            $this->get($pages[0])->assertForbidden();
            $this->get($result)->assertForbidden();
            $this->get(route('quizzes.take', $quiz))->assertForbidden();
            $this->get('/quizzes')->assertOk()->assertDontSee('Colours');
        }
        $this->get($pages[2])->assertForbidden();

        // A question is only reachable through its own bank, and a student who left cannot take the quiz.
        $this->signIn('admin');
        $this->get(route('question-bank.edit', [$this->bank[0], GradeLevel::where('name', 'Class 1')->value('id'), Question::first()]))->assertNotFound();
        $attempt->delete();
        Enrollment::query()->update(['status' => 'dropped']);
        $this->signIn('student');
        $this->post(route('quizzes.start', $quiz))->assertForbidden();

        $this->artisan('school:plan', ['code' => 'OEA', 'plan' => 'basic']);
        $this->signIn('student');
        foreach (['/quizzes', '/question-bank'] as $page) {
            $this->get($page)->assertForbidden();
        }
        $this->get('/dashboard')->assertDontSee('/quizzes"', false);
    }
}
