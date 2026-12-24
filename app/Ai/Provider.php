<?php

namespace App\Ai;

/** A company whose AI answers. Everything else in the app talks to App\Ai\Assistant instead. */
interface Provider
{
    /** Who receives the data, in words people at a school understand. */
    public function name(): string;

    public function isConnected(): bool;

    /**
     * @param  array $schema JSON Schema that the answer must follow
     * @throws ProviderFailed
     */
    public function answer(string $instructions, string $material, array $schema, int $maxTokens): Answer;
}
