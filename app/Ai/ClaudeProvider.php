<?php

namespace App\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIStatusException;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\ConnectException;
use Psr\Http\Client\ClientInterface;
use Throwable;

class ClaudeProvider implements Provider
{
    // Ends before the 100 seconds after which Cloudflare gives up on a page. A retry would not fit, and could be paid for twice.
    private const TIMEOUT = 85;

    public function __construct(private readonly ?ClientInterface $http = null)
    {
    }

    public function name(): string
    {
        return 'Claude, made by Anthropic';
    }

    public function isConnected(): bool
    {
        return filled(config('ai.key'));
    }

    public function answer(string $instructions, string $material, array $schema, int $maxTokens): Answer
    {
        $client = new Client(apiKey: config('ai.key'), requestOptions: [
            'transporter' => $this->http ?? new HttpClient(['timeout' => self::TIMEOUT]),
            'maxRetries'  => 0,
        ]);

        try {
            $message = $client->beta->messages->create(
                model: config('ai.model'),
                maxTokens: $maxTokens,
                system: $instructions,
                messages: [['role' => 'user', 'content' => $material]],
                outputConfig: ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
                // If the model declines by mistake, another Claude model tries.
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (APIStatusException $problem) {
            throw new ProviderFailed($problem->getMessage(), false, $problem);
        } catch (Throwable $problem) {
            throw new ProviderFailed($problem->getMessage(), $this->mayBeCharged($problem), $problem);
        }

        $text = collect($message->content)->last(fn ($block) => $block->type === 'text')?->text;
        $data = $message->stopReason === 'end_turn' ? json_decode($text ?? '', true) : null;

        return new Answer(is_array($data) ? $data : null, $message->model, $message->usage->inputTokens, $message->usage->outputTokens);
    }

    /** After a timeout the answer may have been written and paid for. If the service was never reached, it was not. */
    private function mayBeCharged(?Throwable $problem): bool
    {
        for (; $problem; $problem = $problem->getPrevious()) {
            if ($problem instanceof ConnectException) {
                return ($problem->getHandlerContext()['errno'] ?? null) === CURLE_OPERATION_TIMEDOUT;
            }
        }

        return true;
    }
}
