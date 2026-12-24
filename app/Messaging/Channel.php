<?php

namespace App\Messaging;

use App\Models\MessageDelivery;
use App\Models\User;

/** A way to reach people outside the app. To add one, implement this and list it in config/messaging.php. */
interface Channel
{
    public function label(): string;

    /** Whether the server has what it needs to send. */
    public function isConnected(): bool;

    public function addressOf(User $user): ?string;

    /** Send now, or throw. */
    public function send(MessageDelivery $delivery): void;
}
