<?php

namespace Tests\Feature;

use App\Models\MessageDelivery;
use App\Services\Messenger;
use App\Support\Phone;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\SchoolTestCase;

class WhatsAppTest extends SchoolTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['messaging.whatsapp.token' => 'secret-token', 'messaging.whatsapp.phone_id' => '111', 'messaging.whatsapp.account_id' => '222',
            'messaging.whatsapp.app_secret' => 'app-secret', 'messaging.whatsapp.verify_token' => 'verify-me']);
        $this->user('parent')->update(['phone' => '0300 1234567']);
        Http::preventStrayRequests();
    }

    private function queue(string $type = 'message', string $body = 'School is closed on Monday.'): MessageDelivery
    {
        $parent = $this->user('parent');
        app(Messenger::class)->send($parent->institution, $type, [['student' => $parent->guardian->students->first(), 'users' => collect([$parent]), 'title' => 'Holiday', 'body' => $body]], ['whatsapp']);

        return MessageDelivery::latest('id')->first();
    }

    private function accept(string $id = 'wamid.1'): void
    {
        Http::fake(['*/111/messages' => Http::response(['messages' => [['id' => $id, 'message_status' => 'accepted']]])]);
    }

    private function report(string $status, array $more = [], string $secret = 'app-secret', string $id = 'wamid.1'): TestResponse
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [['id' => $id, 'status' => $status] + $more]]]]]]]);

        return $this->call('POST', '/api/webhooks/whatsapp', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . hash_hmac('sha256', $body, $secret)], content: $body);
    }

    public function test_the_office_can_send_by_whatsapp(): void
    {
        $this->accept();
        $this->signIn('admin');
        $this->submitForm(route('admin.messages'), route('admin.messages.store'), ['title' => 'Holiday', 'body' => "Closed on Monday.\n\nSee  you\tTuesday.", 'channels' => ['whatsapp']])->assertSessionHasNoErrors();
        $this->assertSame(1, app(Messenger::class)->deliver());

        $school = $this->user('admin')->institution->name;
        Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.facebook.com/v26.0/111/messages'
            && $request->hasHeader('Authorization', 'Bearer secret-token')
            && $request['to'] === '+923001234567'
            && $request['template'] === ['name' => 'school_office_message', 'language' => ['code' => 'en'], 'components' => [['type' => 'body', 'parameters' => [
                ['type' => 'text', 'parameter_name' => 'school', 'text' => $school],
                ['type' => 'text', 'parameter_name' => 'title', 'text' => 'Holiday'],
                ['type' => 'text', 'parameter_name' => 'message', 'text' => 'Closed on Monday. See you Tuesday.'],
            ]]]]);
        $this->assertSame(['status' => 'sent', 'provider_id' => 'wamid.1'], MessageDelivery::sole()->only('status', 'provider_id'));
    }

    public function test_each_alert_uses_its_own_template_and_long_texts_fit(): void
    {
        $this->accept();
        $this->queue('attendance', str_repeat('word ', 300));
        app(Messenger::class)->deliver();

        $template = Http::recorded()->first()[0]['template'];
        $this->assertSame('school_attendance_update', $template['name']);
        $text = config('messaging.whatsapp.templates.attendance.text');
        foreach ($template['components'][0]['parameters'] as $parameter) {
            $text = str_replace("{{{$parameter['parameter_name']}}}", $parameter['text'], $text);
        }
        $this->assertLessThanOrEqual(1024, mb_strlen($text));
        $this->assertStringNotContainsString('{{', $text);
    }

    public function test_an_error_from_meta_is_logged(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => '(#132001) Template name does not exist', 'code' => 132001, 'error_data' => ['details' => 'template name (school_office_message) does not exist in en']]], 404)]);
        $delivery = $this->queue();
        app(Messenger::class)->deliver();

        $this->assertSame('queued', $delivery->fresh()->status);
        $this->assertStringContainsString('does not exist in en', $delivery->fresh()->error);
    }

    public function test_delivery_reports_update_the_log_in_any_order(): void
    {
        $this->accept();
        $delivery = $this->queue();
        app(Messenger::class)->deliver();

        $this->report('read', secret: 'wrong')->assertForbidden();
        $this->report('delivered', id: 'wamid.other')->assertOk();
        $this->assertSame('sent', $delivery->fresh()->status);

        foreach (['delivered' => 'delivered', 'sent' => 'delivered', 'read' => 'read', 'failed' => 'read'] as $status => $expected) {
            $this->report($status)->assertOk();
            $this->assertSame($expected, $delivery->fresh()->status);
        }
        $this->report('delivered')->assertOk();
        $this->assertSame('read', $delivery->fresh()->status);
        $this->call('POST', '/api/webhooks/whatsapp', content: '{}')->assertForbidden();
    }

    public function test_a_number_without_whatsapp_shows_as_failed_and_can_be_sent_again(): void
    {
        $this->accept();
        $delivery = $this->queue();
        app(Messenger::class)->deliver();
        $this->report('failed', ['errors' => [['code' => 131026, 'title' => 'Message undeliverable', 'error_data' => ['details' => 'Message Undeliverable.']]]])->assertOk();

        $this->signIn('admin');
        $this->get(route('admin.messages'))->assertOk()->assertSee('Message Undeliverable.');
        $this->submitForm(route('admin.messages'), route('admin.messages.retry', $delivery))->assertSessionHas('success');
        $this->assertSame(1, app(Messenger::class)->deliver());
        $this->assertSame('sent', $delivery->fresh()->status);
    }

    public function test_a_report_that_beats_the_reply_is_kept(): void
    {
        $delivery = $this->queue();
        $delivery->update(['provider_id' => 'wamid.1']);
        Http::fake(['*' => function () {
            $this->report('delivered')->assertOk();

            return Http::response(['messages' => [['id' => 'wamid.1']]]);
        }]);
        app(Messenger::class)->deliver();
        $this->assertSame('delivered', $delivery->fresh()->status);
    }

    public function test_meta_can_verify_the_webhook_address(): void
    {
        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.challenge=12345&hub.verify_token=verify-me')->assertOk()->assertContent('12345');
        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.challenge=12345&hub.verify_token=no')->assertForbidden();

        config(['messaging.whatsapp.verify_token' => null, 'messaging.whatsapp.app_secret' => null]);
        $this->get('/api/webhooks/whatsapp?hub.challenge=12345&hub.verify_token=')->assertForbidden();
        $this->report('read', secret: '')->assertForbidden();
    }

    public function test_templates_are_sent_for_approval(): void
    {
        Http::fake(['*/222/message_templates' => Http::sequence()->push(['id' => '1', 'status' => 'PENDING'])->push(['id' => '2', 'status' => 'APPROVED'])
            ->push(['error' => ['message' => 'Invalid parameter', 'error_user_msg' => 'There is already English content for this template.']], 400)]);
        $this->artisan('whatsapp:templates')->expectsOutput('school_attendance_update: PENDING')->expectsOutput('school_exam_update: APPROVED')
            ->expectsOutput('school_office_message: WhatsApp: There is already English content for this template.')->assertFailed();
        Http::assertSent(fn (Request $request) => $request['components'][0]['example']['body_text_named_params'][0] === ['param_name' => 'school', 'example' => 'City Grammar School']);

        config(['messaging.whatsapp.token' => null]);
        $this->artisan('whatsapp:templates')->assertFailed();
        $this->assertArrayNotHasKey('whatsapp', app(Messenger::class)->channels());
    }

    public function test_phone_numbers_get_a_country_code(): void
    {
        foreach (['0300-1234567' => '+923001234567', '+92 300 1234567' => '+923001234567', '+971 50 123 4567' => '+971501234567', '00971501234567' => '+971501234567', '021 34567890' => null, '' => null] as $typed => $expected) {
            $this->assertSame($expected, Phone::international($typed));
        }
    }
}
