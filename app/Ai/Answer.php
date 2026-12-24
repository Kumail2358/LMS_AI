<?php

namespace App\Ai;

final class Answer
{
    /** @param ?array $data null when the AI declined or did not finish. It is still paid for. */
    public function __construct(
        public readonly ?array $data,
        public readonly string $model,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
    ) {
    }
}
