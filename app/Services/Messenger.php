<?php

namespace App\Services;

use App\Messaging\Channel;
use App\Models\Institution;
use App\Models\MessageDelivery;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * The one way to tell people something. It always shows in the app, and also goes out by email or any
 * other connected channel. Outside messages wait in message_deliveries, so a slow mail server never
 * holds up the page, and "messages:send" sends them each minute.
 */
class Messenger
{
    /** Alerts the system sends by itself. The school picks the channels for each. */
    public const ALERTS = ['attendance' => 'Absence alerts', 'exam' => 'Date sheets and results', 'homework' => 'Homework reminders', 'leave' => 'Staff leave', 'payroll' => 'Payslips'];

    private const MAX_ATTEMPTS = 3;

    /** @return array<string, Channel> channels that are ready to send */
    public function channels(): array
    {
        return array_filter(array_map(fn (string $class) => app($class), config('messaging.channels')), fn (Channel $channel) => $channel->isConnected());
    }

    /**
     * @param iterable<array{student: ?\App\Models\Student, users: Collection<int, User>, title: string, body: string}> $messages
     * @param string[]|null $channels null uses the school's choice for this kind of alert
     */
    public function send(Institution $school, string $type, iterable $messages, ?array $channels = null): void
    {
        $channels = array_intersect_key($this->channels(), array_flip($channels ?? $school->alert_channels[$type] ?? []));
        $inApp    = $outside = [];

        foreach ($messages as ['student' => $student, 'users' => $users, 'title' => $title, 'body' => $body]) {
            foreach ($users->filter()->where('is_active', true)->unique('id') as $user) {
                $times   = ['created_at' => now(), 'updated_at' => now()];
                $inApp[] = ['user_id' => $user->id, 'type' => $type, 'title' => $title, 'body' => $body, 'data' => $student ? json_encode(['student_id' => $student->id]) : null] + $times;

                foreach ($channels as $key => $channel) {
                    $address   = $channel->addressOf($user);
                    $outside[] = ['institution_id' => $school->id, 'campus_id' => $student ? $student->campus_id : $user->campus_id, 'user_id' => $user->id, 'channel' => $key, 'type' => $type,
                        'address' => $address, 'title' => $title, 'body' => $body, 'status' => $address ? 'queued' : 'skipped'] + $times;
                }
            }
        }

        collect($inApp)->chunk(500)->each(fn ($rows) => Notification::insert($rows->all()));
        collect($outside)->chunk(500)->each(fn ($rows) => MessageDelivery::insert($rows->all()));
    }

    /** Send what is waiting, for at most $seconds. Returns how many were sent. */
    public function deliver(int $seconds = 50): int
    {
        // A crash may have come before or after the message went out, so these are not sent again by themselves.
        MessageDelivery::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(15))
            ->update(['status' => 'failed', 'error' => 'The server stopped while sending. It may have arrived.']);

        $channels = $this->channels();
        $until    = now()->addSeconds($seconds);
        $sent     = 0;

        while (now()->lt($until)) {
            $delivery = MessageDelivery::where('status', 'queued')->whereIn('channel', array_keys($channels))
                ->where(fn ($q) => $q->whereNull('send_after')->orWhere('send_after', '<=', now()))->orderBy('id')->first();

            if (!$delivery) {
                break;
            }
            // Claimed in one step, so two runs at once never send the same message twice.
            if (!MessageDelivery::whereKey($delivery->id)->where('status', 'queued')->update(['status' => 'sending', 'attempts' => $delivery->attempts + 1])) {
                continue;
            }
            $delivery->refresh();

            try {
                $channels[$delivery->channel]->send($delivery);
                $delivery->update(['sent_at' => now(), 'error' => null, 'send_after' => null]);
                // A fast delivery report may already say more than "sent".
                MessageDelivery::whereKey($delivery->id)->where('status', 'sending')->update(['status' => 'sent']);
                $sent++;
            } catch (Throwable $problem) {
                report($problem);
                $delivery->update(['error' => Str::limit($problem->getMessage(), 250)] + ($delivery->attempts < self::MAX_ATTEMPTS
                    ? ['status' => 'queued', 'send_after' => now()->addMinutes(5 * $delivery->attempts)]
                    : ['status' => 'failed']));
            }
        }

        return $sent;
    }
}
