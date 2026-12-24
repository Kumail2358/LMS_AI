<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountInvitation extends Notification
{
    use Queueable;

    public function __construct(private readonly string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $school = $notifiable->institution?->name ?? config('app.name');

        return (new MailMessage)
            ->subject("Your {$school} account")
            ->greeting("Hello {$notifiable->name},")
            ->line("An account has been created for you at {$school}.")
            ->line("Your sign-in email is {$notifiable->email}.")
            ->action('Choose your password', route('invitation.accept', [
                'token' => $this->token,
                'email' => $notifiable->email,
            ]))
            ->line('This link works for 7 days. After that, ask the school office for a new one.');
    }
}
