<?php

namespace App\Http\Controllers;

use App\Models\MessageDelivery;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Delivery reports from Meta: whether a WhatsApp message arrived, was read or failed. */
class WhatsAppWebhookController extends Controller
{
    /**
     * Reports can arrive twice or out of order, so each one may only follow these statuses.
     * A message marked failed after a server crash may still have arrived.
     */
    private const FOLLOWS = [
        'delivered' => ['sending', 'sent', 'failed'],
        'read'      => ['sending', 'sent', 'failed', 'delivered'],
        'failed'    => ['sending', 'sent'],
    ];

    /** Meta calls this once, when the address is entered in its dashboard. */
    public function verify(Request $request)
    {
        $token = (string) config('messaging.whatsapp.verify_token');
        abort_unless($token !== '' && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'))->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request)
    {
        $secret = (string) config('messaging.whatsapp.app_secret');
        abort_unless($secret !== '' && hash_equals('sha256=' . hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Hub-Signature-256')), 403);

        foreach ($request->input('entry.*.changes.*.value.statuses.*') ?? [] as $report) {
            if (!isset($report['id'], self::FOLLOWS[$report['status'] ?? ''])) {
                continue;
            }
            $error = $report['errors'][0] ?? [];

            MessageDelivery::where('channel', 'whatsapp')->where('provider_id', $report['id'])->whereIn('status', self::FOLLOWS[$report['status']])->update([
                'status' => $report['status'],
                'error'  => $report['status'] === 'failed' ? Str::limit($error['error_data']['details'] ?? $error['title'] ?? 'WhatsApp could not deliver it.', 250) : null,
            ]);
        }

        return response()->noContent(200);
    }
}
