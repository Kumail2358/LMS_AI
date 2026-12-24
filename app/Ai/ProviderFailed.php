<?php

namespace App\Ai;

use RuntimeException;
use Throwable;

/** The AI service gave no answer at all. */
class ProviderFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $mayBeCharged, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
