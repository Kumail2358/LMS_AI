<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\FeeType;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\MessageDelivery;
use App\Models\Notification;
use App\Models\Student;
use App\Models\User;
use App\Services\ClassRegister;
use App\Services\Messenger;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\SchoolTestCase;

class MessagingTest extends SchoolTestCase
{
    private function write(array $input = [])
    {
        return $this->submitForm(route('admin.messages'), route('admin.messages.store'), $input + ['title' => 'Fees', 'body' => 'Dear parent, {student} of {class} owes {due}.']);
    }

    private function emails()
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages();
    }

    private function queued(array $data = []): MessageDelivery
    {
        return MessageDelivery::create($data + ['institution_id' => $this->user('admin')->institution_id, 'user_id' => $this->user('parent')->id,
            'channel' => 'email', 'address' => 'parent@omniedu.edu', 'title' => 'Hi', 'body' => 'Text', 'status' => 'queued']);
    }

    public function test_a_message_goes_to_the_app_and_by_email_with_each_childs_details(): void
    {
        $this->signIn('admin');
        $student = Student::first();
        $this->write(['audience' => 'overdue'])->assertSessionHasErrors('audience');
        session()->forget('_old_input');

        Invoice::create(['institution_id' => $student->institution_id, 'student_id' => $student->id, 'fee_type_id' => FeeType::first()->id, 'amount' => 1500, 'net_amount' => 1500, 'due_date' => today()->subDay()]);
        $this->write(['audience' => 'overdue', 'channels' => ['email']])->assertSessionHas('success', 'Message sent to the parents of 1 student(s).');

        $text = "Dear parent, {$student->user->name} of {$student->gradeLevel->name} owes Rs. 1,500.00.";
        $this->assertSame($text, Notification::where('user_id', $this->user('parent')->id)->sole()->body);
        $this->assertCount(0, $this->emails(), 'The page must not wait for the mail server.');

        $this->artisan('messages:send')->expectsOutput('1 message(s) sent.')->assertSuccessful();
        $this->artisan('messages:send')->expectsOutput('0 message(s) sent.');
        $email = $this->emails()->sole()->getOriginalMessage();
        $this->assertSame(['Fees', 'parent@omniedu.edu'], [$email->getSubject(), $email->getTo()[0]->getAddress()]);
        $this->assertStringContainsString($text, $email->getTextBody());
        $this->assertSame('sent', MessageDelivery::sole()->status);
        $this->get(route('admin.messages', ['status' => 'sent']))->assertOk()->assertSee('parent@omniedu.edu');
        $this->get(route('admin.messages', ['status' => 'failed']))->assertOk()->assertDontSee('parent@omniedu.edu');
    }

    public function test_pressing_send_twice_sends_once_and_unknown_channels_are_refused(): void
    {
        $this->signIn('admin');
        $data = ['form_id' => '7f1f0a52-6f0e-4c39-9b0f-0d5a7a3f1c11', 'audience' => 'all', 'title' => 'Hi', 'body' => 'Text'];
        $this->post(route('admin.messages.store'), $data + ['channels' => ['pigeon']])->assertSessionHasErrors('channels.0');
        $this->post(route('admin.messages.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.messages.store'), $data)->assertSessionHas('success', 'This message was already sent.');
        $this->assertSame(1, Notification::where('type', 'message')->count());
        $this->assertSame(0, MessageDelivery::count());
    }

    public function test_alerts_use_the_channels_the_school_chose(): void
    {
        $admin   = $this->signIn('admin');
        $section = \App\Models\ClassSection::first();
        $absent  = fn (int $daysAgo) => app(ClassRegister::class)->save($section, today()->subDays($daysAgo), [Student::first()->id => 'absent'], [], $admin);

        $absent(0);
        $this->assertSame([1, 0], [Notification::where('type', 'attendance')->count(), MessageDelivery::count()]);

        $this->submitForm(route('admin.messages'), route('admin.messages.alerts'), ['alerts[attendance]' => ['email']])->assertSessionHasNoErrors();
        $this->assertSame(['attendance' => ['email']], $admin->institution->fresh()->alert_channels);
        \App\Models\DailyAttendance::query()->delete();
        $absent(0);
        $this->assertSame('Absent from school', MessageDelivery::sole()->title);
    }

    public function test_a_parent_without_an_email_is_logged_and_a_left_account_is_not_messaged(): void
    {
        $this->signIn('admin');
        $this->user('parent')->update(['email' => null]);
        $this->write(['channels' => ['email']])->assertSessionHasNoErrors();
        $this->assertSame('skipped', MessageDelivery::sole()->status);
        $this->get(route('admin.messages'))->assertSee('No address');

        User::whereHas('role', fn ($q) => $q->where('slug', 'parent'))->update(['is_active' => false]);
        session()->forget('_old_input');
        $this->write(['channels' => ['email']]);
        $this->assertSame(1, MessageDelivery::count());
    }

    public function test_a_failing_mail_server_is_tried_three_times_then_logged(): void
    {
        $this->signIn('admin');
        $delivery = $this->queued();
        $this->partialMock(\App\Messaging\EmailChannel::class, fn ($mock) => $mock->shouldReceive('send')->times(3)->andThrow(new RuntimeException('Mail server is down')));

        foreach (['queued', 'queued', 'failed'] as $status) {
            app(Messenger::class)->deliver();
            app(Messenger::class)->deliver();
            $this->assertSame($status, $delivery->fresh()->status);
            $this->travel(20)->minutes();
        }
        $this->get(route('admin.messages'))->assertSee('Mail server is down');

        $this->app->forgetInstance(\App\Messaging\EmailChannel::class);
        $this->submitForm(route('admin.messages'), route('admin.messages.retry', $delivery))->assertSessionHas('success');
        $this->assertSame(1, app(Messenger::class)->deliver());
        $this->post(route('admin.messages.retry', $delivery))->assertSessionHas('error');

        // Stopped half-way: never sent again without someone asking.
        $stuck = $this->queued(['status' => 'sending']);
        $this->travel(20)->minutes();
        $this->assertSame(0, app(Messenger::class)->deliver());
        $this->assertSame('failed', $stuck->fresh()->status);
    }

    public function test_the_log_and_messages_stay_inside_the_school_and_campus(): void
    {
        $admin  = $this->signIn('admin');
        $campus = Campus::create(['institution_id' => $admin->institution_id, 'name' => 'Gulshan']);
        $here   = $this->queued(['campus_id' => Student::first()->campus_id, 'status' => 'failed', 'title' => 'Main only']);

        $admin->update(['campus_id' => $campus->id]);
        $this->get(route('admin.messages'))->assertOk()->assertDontSee('Main only');
        $this->post(route('admin.messages.retry', $here))->assertForbidden();
        $this->write()->assertSessionHasErrors('audience');

        $other = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $this->actingAs(User::factory()->create(['institution_id' => $other->id, 'role_id' => $admin->role_id]));
        $this->get(route('admin.messages'))->assertOk()->assertDontSee('Main only');
        $this->post(route('admin.messages.retry', $here))->assertForbidden();
        $this->signIn('parent');
        $this->get(route('admin.messages'))->assertForbidden();
    }

    public function test_the_log_mailer_does_not_count_as_connected(): void
    {
        config(['mail.default' => 'log']);
        $this->signIn('admin');
        $this->get(route('admin.messages'))->assertOk()->assertSee('Email and WhatsApp are not connected yet');
    }
}
