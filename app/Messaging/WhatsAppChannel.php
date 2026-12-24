<?php

namespace App\Messaging;

use App\Models\MessageDelivery;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Sends through Meta's WhatsApp Cloud API, which only lets a business start a chat with an approved template. */
class WhatsAppChannel implements Channel
{
    /** Meta's limit for the whole text of a template message. */
    private const MAX_LENGTH = 1024;

    public function label(): string
    {
        return 'WhatsApp';
    }

    public function isConnected(): bool
    {
        return config('messaging.whatsapp.token') && config('messaging.whatsapp.phone_id');
    }

    public function addressOf(User $user): ?string
    {
        return Phone::international($user->phone);
    }

    public function send(MessageDelivery $delivery): void
    {
        $templates = config('messaging.whatsapp.templates');
        $template  = $templates[$delivery->type] ?? $templates['message'];

        $response = $this->request()->post('/' . config('messaging.whatsapp.phone_id') . '/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $delivery->address,
            'type'              => 'template',
            'template'          => [
                'name'       => $template['name'],
                'language'   => ['code' => config('messaging.whatsapp.language')],
                'components' => [['type' => 'body', 'parameters' => $this->parameters($template['text'], $delivery)]],
            ],
        ]);

        // Saved at once, because the first delivery report can arrive within a second.
        $delivery->update(['provider_id' => $this->check($response)->json('messages.0.id')]);
    }

    /** Ask Meta to approve a template. Returns its status, such as PENDING. */
    public function submitTemplate(array $template): string
    {
        $examples = ['school' => 'City Grammar School', 'title' => 'School fees', 'message' => 'Hamza Ali was marked absent today, 24 Dec 2026.'];

        $response = $this->request()->post('/' . config('messaging.whatsapp.account_id') . '/message_templates', [
            'name'             => $template['name'],
            'language'         => config('messaging.whatsapp.language'),
            'category'         => 'utility',
            'parameter_format' => 'named',
            'components'       => [[
                'type'    => 'body',
                'text'    => $template['text'],
                'example' => ['body_text_named_params' => array_map(fn (string $name) => ['param_name' => $name, 'example' => $examples[$name]], $this->names($template['text']))],
            ]],
        ]);

        return $this->check($response)->json('status', 'PENDING');
    }

    private function parameters(string $text, MessageDelivery $delivery): array
    {
        // Meta refuses values with line breaks, tabs or runs of spaces.
        $values = array_map(fn (string $value) => Str::squish($value), ['school' => $delivery->institution->name, 'title' => $delivery->title, 'message' => $delivery->body]);
        $names  = $this->names($text);
        $room   = self::MAX_LENGTH - mb_strlen($text) - collect($values)->only($names)->except('message')->sum(fn (string $value) => mb_strlen($value));

        // The full text is always in the app.
        $values['message'] = Str::limit($values['message'], $room - 3);

        return array_map(fn (string $name) => ['type' => 'text', 'parameter_name' => $name, 'text' => $values[$name]], $names);
    }

    /** @return string[] the {{values}} in a template */
    private function names(string $text): array
    {
        preg_match_all('/{{(\w+)}}/', $text, $matches);

        return $matches[1];
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(config('messaging.whatsapp.url'))->withToken(config('messaging.whatsapp.token'))->acceptJson()->timeout(15);
    }

    private function check(Response $response): Response
    {
        if ($response->failed()) {
            throw new RuntimeException('WhatsApp: ' . ($response->json('error.error_data.details') ?? $response->json('error.error_user_msg') ?? $response->json('error.message') ?? "error {$response->status()}"));
        }

        return $response;
    }
}
