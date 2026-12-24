<?php

namespace App\Messaging;

use App\Models\MessageDelivery;
use App\Models\User;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

class EmailChannel implements Channel
{
    public function label(): string
    {
        return 'Email';
    }

    public function isConnected(): bool
    {
        // The "log" mailer only writes to a file on the server.
        return config('mail.default') !== 'log';
    }

    public function addressOf(User $user): ?string
    {
        return $user->email;
    }

    public function send(MessageDelivery $delivery): void
    {
        $school = $delivery->institution->name;

        Mail::raw("{$delivery->body}\n\n{$school}", fn (Message $message) => $message
            ->to($delivery->address)
            ->from(config('mail.from.address'), $school)
            ->subject($delivery->title));
    }
}
