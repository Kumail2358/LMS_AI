<?php

namespace Tests\Feature;

use App\Ai\Answer;
use App\Ai\ClaudeProvider;
use App\Ai\Provider;
use App\Ai\ProviderFailed;
use App\Models\AiReport;
use App\Models\AiRequest;
use App\Models\Campus;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\DailyAttendance;
use App\Models\Exam;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Services\SchoolReport;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Carbon;
use Tests\SchoolTestCase;

class AiReportsTest extends SchoolTestCase
{
    private const WORDS = ['summary' => 'A steady month.', 'good' => ['Attendance rose.'], 'attention' => ['Fees are late.'], 'actions' => ['Call the families.']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-20 09:00'));
    }

    /** Stands in for the AI company and remembers what it was sent. */
    private function provider(Answer|ProviderFailed|null $result = null): object
    {
        $provider = new class($result ?? new Answer(self::WORDS, 'claude-opus-5-6', 1000, 1000)) implements Provider {
            public array $received = [];

            public function __construct(public Answer|ProviderFailed $result)
            {
            }

            public function name(): string { return 'Test AI'; }

            public function isConnected(): bool { return true; }

            public function answer(string $instructions, string $material, array $schema, int $maxTokens): Answer
            {
                $this->received[] = $material;

                return $this->result instanceof Answer ? $this->result : throw $this->result;
            }
        };
        $this->app->instance(Provider::class, $provider);

        return $provider;
    }

    private function officer(array $permissions, ?int $campusId = null): User
    {
        $role = Role::create(['institution_id' => $this->user('admin')->institution_id, 'name' => 'Officer ' . Role::count(), 'permissions' => $permissions]);

        return User::factory()->create(['institution_id' => $role->institution_id, 'role_id' => $role->id, 'campus_id' => $campusId]);
    }

    private function mark(array $days, ?Student $student = null): void
    {
        foreach ($days as $date => $status) {
            DailyAttendance::create(['student_id' => ($student ?? Student::first())->id, 'class_section_id' => ClassSection::first()->id, 'date' => $date, 'status' => $status]);
        }
    }

    private function write(array $data = [])
    {
        return $this->submitForm(route('admin.reports'), route('admin.reports.write'), $data);
    }

    private function limit(string|int $rupees)
    {
        $this->signIn('admin');

        return $this->submitForm(route('admin.institution'), route('admin.institution.ai'), ['ai_rupees_per_student' => $rupees]);
    }

    public function test_the_figures_are_worked_out_here(): void
    {
        $admin   = $this->signIn('admin');
        $student = Student::first();
        $this->mark(['2026-11-30' => 'absent', '2026-11-02' => 'present', '2026-12-01' => 'present', '2026-12-02' => 'late', '2026-12-03' => 'excused']);

        $exam = Exam::create(['institution_id' => $admin->institution_id, 'academic_year_id' => ClassSection::first()->academic_year_id, 'name' => 'First Term', 'results_published_at' => '2026-12-10 10:00']);
        $paper = $exam->papers()->create(['grade_level_id' => ClassSection::first()->grade_level_id, 'subject_id' => Course::first()->subject_id, 'total_marks' => 50, 'pass_marks' => 20]);
        $away = Student::create(['user_id' => User::factory()->create(['institution_id' => $admin->institution_id])->id, 'institution_id' => $admin->institution_id, 'campus_id' => $student->campus_id, 'student_id' => 'S-2', 'status' => 'alumni']);
        $paper->marks()->create(['student_id' => $student->id, 'marks' => 40]);
        $paper->marks()->create(['student_id' => $away->id, 'marks' => null]);

        Invoice::query()->delete();
        $invoice = Invoice::create(['institution_id' => $admin->institution_id, 'student_id' => $student->id, 'fee_type_id' => FeeType::first()->id, 'amount' => 5000, 'net_amount' => 5000, 'due_date' => '2026-12-10', 'status' => 'partial']);
        $invoice->payments()->create(['amount' => 2000, 'currency' => 'PKR', 'status' => 'success', 'gateway' => 'cash', 'paid_at' => '2026-12-05']);

        $figures = app(SchoolReport::class)->figures($admin, Carbon::parse('2026-12-01'), null);

        $this->assertSame([1, false], [$figures['active_students'], $figures['month_is_over']]);
        $this->assertEquals(['percent' => 66.7, 'change' => 16.7], array_diff_key($figures['attendance'], ['classes' => 1]));
        $this->assertCount(1, $figures['attendance']['classes']);
        $this->assertEquals(['average_percent' => 80, 'passed_percent' => 100, 'students' => 1, 'absent' => 1], array_diff_key($figures['exam_results'][0]['papers'][0], ['class' => 1, 'subject' => 1]));
        $this->assertEquals([2000, 3000, 1], [$figures['money']['fees_received'], $figures['money']['overdue_today'], $figures['money']['students_overdue_today']]);

        $this->get(route('admin.reports'))->assertOk()->assertSee('66.7%')->assertSee('16.7 points higher')->assertSee('First Term')->assertSee('Rs. 3,000.00');
        $this->get(route('admin.reports', ['month' => '2026-10']))->assertOk()->assertSee('No class register was marked')->assertSee('No exam results');
        $this->get(route('admin.reports', ['month' => '2027-01']))->assertSessionHasErrors('month');
    }

    public function test_the_ai_writes_a_summary_without_seeing_a_name(): void
    {
        $provider = $this->provider();
        $this->signIn('admin');
        $this->mark(['2026-12-01' => 'present']);

        $this->write()->assertRedirect(route('admin.reports', ['month' => '2026-12']))->assertSessionHas('success');
        $this->get(route('admin.reports'))->assertSee('A steady month.')->assertSee('Call the families.')->assertSee('Written by AI')->assertDontSee('The figures have changed');

        foreach (User::pluck('name')->merge(User::pluck('email')) as $private) {
            $this->assertStringNotContainsString($private, $provider->received[0]);
        }

        // Written again in place, and marked as old once a figure changes.
        $this->mark(['2026-12-02' => 'absent']);
        $this->get(route('admin.reports'))->assertSee('The figures have changed');
        $this->write()->assertSessionHas('success');
        $this->get(route('admin.reports'))->assertDontSee('The figures have changed');
        $this->assertSame([1, 2], [AiReport::count(), AiRequest::where('status', 'done')->count()]);
        $this->assertEqualsWithDelta(0.048, $this->user('admin')->institution->aiUsed(), 0.000001);

        $this->get(route('admin.ai-usage'))->assertOk()->assertSee('4.8% of the allowance')->assertSee('School report');
    }

    public function test_money_and_other_campuses_stay_with_those_who_may_see_them(): void
    {
        $provider = $this->provider();
        $this->signIn('admin');
        $this->write()->assertSessionHas('success');
        $this->assertStringContainsString('fees_received', $provider->received[0]);

        $this->actingAs($this->officer(['reports.view']));
        $this->get(route('admin.reports'))->assertOk()->assertDontSee('A steady month.')->assertDontSee('Fees received');
        $this->write()->assertSessionHas('success');
        $this->assertStringNotContainsString('fees_received', $provider->received[1]);
        $this->get(route('admin.ai-usage'))->assertForbidden();

        $other = Campus::create(['institution_id' => $this->user('admin')->institution_id, 'name' => 'North', 'code' => 'N']);
        $this->mark(['2026-12-01' => 'present']);
        $this->actingAs($this->officer(['reports.view'], $other->id));
        $this->get(route('admin.reports'))->assertOk()->assertDontSee('A steady month.')->assertSee('No class register was marked');
        $this->post(route('admin.reports.write'), ['campus_id' => Campus::min('id')])->assertSessionHasErrors('campus_id');
        $this->write()->assertSessionHas('success');
        $this->assertSame($other->id, AiReport::latest('id')->value('campus_id'));
    }

    public function test_a_school_stops_at_its_limit(): void
    {
        $provider = $this->provider();
        $school   = $this->signIn('admin')->institution;
        AiRequest::create(['institution_id' => $school->id, 'feature' => 'ai-reports', 'model' => 'claude-opus-5-6', 'status' => 'done', 'cost' => 0.95]);

        $this->write()->assertSessionHas('error', "Your school has used its AI allowance for this month. It starts again on 1 January.");
        $this->assertSame([[], 1], [$provider->received, AiRequest::count()]);

        // One student at Rs. 1,380 is 5 dollars.
        $this->artisan('school:ai-max', ['code' => 'OEA', 'rupees' => '1380'])->assertSuccessful();
        $this->write()->assertSessionHas('error');
        $this->limit(1380)->assertSessionHas('success', 'AI limit saved.');
        $this->write()->assertSessionHas('success');

        $this->limit(0)->assertSessionHas('success', 'AI is now off for your school.');
        $this->write()->assertSessionHas('error', 'Your school has no AI allowance.');
        $this->get(route('admin.ai-usage'))->assertSee('no AI allowance');
        $this->limit(20)->assertSessionHasNoErrors();
        $this->write()->assertSessionHas('error');
        $this->travelTo(Carbon::parse('2027-01-01 09:00'));
        $this->write()->assertSessionHas('success');
    }

    public function test_a_school_chooses_its_limit_up_to_a_maximum(): void
    {
        $school = $this->signIn('admin')->institution;
        $this->get(route('admin.institution'))->assertSee('From 0 to 50.')->assertSee('value="20"', false);

        foreach (['50.01', '-1', 'lots', ''] as $bad) {
            $this->limit($bad)->assertSessionHasErrors('ai_rupees_per_student');
            session()->forget(['errors', '_old_input']);
        }
        $this->limit('35.50')->assertSessionHasNoErrors();
        $this->assertSame(35.5, $school->fresh()->aiRupeesPerStudent());

        // A lower maximum applies at once, and a school cannot raise it through any form.
        $this->artisan('school:ai-max', ['code' => 'OEA', 'rupees' => '10'])
            ->expectsOutput("{$school->name} can choose up to Rs. 10 for each student. Its limit is now Rs. 10.")->assertSuccessful();
        $this->put(route('admin.institution.ai'), ['ai_rupees_per_student' => 5, 'ai_max_rupees_per_student' => 900]);
        $this->assertSame([5.0, 10.0], [$school->fresh()->aiRupeesPerStudent(), $school->fresh()->aiMaxRupeesPerStudent()]);
        $this->artisan('school:ai-max', ['code' => 'OEA', 'rupees' => 'usual'])->assertSuccessful();
        $this->assertSame(50.0, $school->fresh()->aiMaxRupeesPerStudent());
        $this->artisan('school:ai-max', ['code' => 'OEA', 'rupees' => 'lots'])->assertFailed();
        $this->artisan('school:ai-max', ['code' => 'NOPE', 'rupees' => '1'])->assertFailed();

        $this->actingAs($this->officer(['reports.view']));
        $this->put(route('admin.institution.ai'), ['ai_rupees_per_student' => 1])->assertForbidden();
        $this->artisan('school:plan', ['code' => 'OEA', 'plan' => 'basic']);
        $this->signIn('admin');
        $this->get(route('admin.institution'))->assertOk()->assertDontSee('AI limit');
        $this->put(route('admin.institution.ai'), ['ai_rupees_per_student' => 1])->assertForbidden();
    }

    public function test_failures_are_explained_logged_and_counted_fairly(): void
    {
        $this->signIn('admin');
        $school = $this->user('admin')->institution;

        $this->provider(new ProviderFailed('Refused', false));
        $this->write()->assertSessionHas('error', 'The AI service did not answer. Please try again in a few minutes.');
        $this->assertSame(0.0, $school->aiUsed());

        // It may have been answered and paid for, so the whole amount set aside is kept.
        $this->provider(new ProviderFailed('Timed out', true));
        $this->write()->assertSessionHas('error');
        $this->assertGreaterThan(0.08, $used = $school->aiUsed());

        $this->provider(new Answer(null, 'a-new-model', 1000, 1000));
        $this->write()->assertSessionHas('error', 'The AI could not finish this. Please try again.');
        $this->assertEqualsWithDelta($used + 0.03, $school->aiUsed(), 0.000001);

        $this->assertSame(['failed', 'failed', 'unanswered'], AiRequest::orderBy('id')->pluck('status')->all());
        $this->assertSame(0, AiReport::count());
    }

    public function test_without_a_key_or_the_plan_there_is_no_ai(): void
    {
        $this->signIn('admin');
        $this->get(route('admin.reports'))->assertOk()->assertSee('not switched on')->assertDontSee('Write with AI');
        $this->post(route('admin.reports.write'))->assertSessionHas('error', 'AI is not switched on for this site yet.');

        $this->artisan('school:plan', ['code' => 'OEA', 'plan' => 'basic']);
        $this->actingAs($this->user('admin'));
        $this->get(route('admin.reports'))->assertForbidden();
        $this->post(route('admin.reports.write'))->assertForbidden();
        $this->get('/dashboard')->assertDontSee('School Report');
    }

    public function test_claude_is_asked_and_understood(): void
    {
        config(['ai.key' => 'test-key']);
        $sent  = [];
        $reply = fn (string $stop, string $text) => new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_reason' => $stop, 'stop_sequence' => null,
            'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'x'], ['type' => 'text', 'text' => $text]],
            'usage' => ['input_tokens' => 700, 'output_tokens' => 300],
        ]));
        $error = new Response(400, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"invalid_request_error","message":"Bad"}}');
        // Each is tried twice: 7 is no connection, 28 is no answer in time.
        $lost  = fn (int $errno) => array_fill(0, 2, new ConnectException('Lost', new Request('POST', '/'), null, ['errno' => $errno]));
        $stack = HandlerStack::create(new MockHandler([$reply('end_turn', json_encode(self::WORDS)), $reply('refusal', ''), $reply('max_tokens', '{"summary":'), $error, ...$lost(7), ...$lost(28)]));
        $stack->push(Middleware::history($sent));
        $claude = new ClaudeProvider(new HttpClient(['handler' => $stack, 'http_errors' => false]));
        $ask    = fn () => $claude->answer('Be brief.', '{"a":1}', ['type' => 'object'], 500);

        $answer = $ask();
        $this->assertSame([self::WORDS, 'claude-opus-5-6', 700, 300], [$answer->data, $answer->model, $answer->inputTokens, $answer->outputTokens]);
        $this->assertNull($ask()->data);
        $this->assertNull($ask()->data);

        $body = json_decode((string) $sent[0]['request']->getBody(), true);
        $this->assertSame('Bearer test-key', $sent[0]['request']->getHeaderLine('Authorization'));
        $this->assertSame(['claude-opus-5-6', 500, 'Be brief.', 'default', 'json_schema', 'medium'],
            [$body['model'], $body['max_tokens'], $body['system'], $body['fallbacks'], $body['output_config']['format']['type'], $body['output_config']['effort']]);

        foreach (['error' => false, 'no connection' => false, 'timeout' => true] as $case => $charged) {
            try {
                $ask();
                $this->fail("Claude's {$case} was ignored.");
            } catch (ProviderFailed $problem) {
                $this->assertSame($charged, $problem->mayBeCharged, $case);
            }
        }
        $this->assertCount(8, $sent);
    }
}
