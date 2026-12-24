<?php

namespace App\Ai;

use App\Models\AiRequest;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The only way to the AI. It keeps every school within its monthly limit and writes down each use. */
class Assistant
{
    public function __construct(private readonly Provider $provider)
    {
    }

    public function isConnected(): bool
    {
        return $this->provider->isConnected();
    }

    public function providerName(): string
    {
        return $this->provider->name();
    }

    /**
     * @param  string $feature one of AiRequest::FEATURES
     * @param  string $material what the AI works on. Leave out names of students where the work does not need them.
     * @param  array  $schema JSON Schema that the answer must follow
     * @throws AiUnavailable
     */
    public function ask(User $user, string $feature, string $instructions, string $material, array $schema, int $maxTokens = 4000): array
    {
        if (!$this->isConnected()) {
            throw new AiUnavailable('AI is not switched on for this site yet.');
        }

        // Urdu and other scripts take up to about one token a byte, so this is never too low.
        $most    = $this->cost(config('ai.model'), strlen($instructions . $material . json_encode($schema)) + 1000, $maxTokens);
        $request = $this->reserve($user, $feature, $most);

        try {
            $answer = $this->provider->answer($instructions, $material, $schema, $maxTokens);
        } catch (ProviderFailed $problem) {
            report($problem);
            $request->update(['status' => 'failed', 'cost' => $problem->mayBeCharged ? $most : 0]);

            throw new AiUnavailable('The AI service did not answer. Please try again in a few minutes.', 0, $problem);
        }

        $request->update([
            'status'        => $answer->data === null ? 'unanswered' : 'done',
            'model'         => $answer->model,
            'input_tokens'  => $answer->inputTokens,
            'output_tokens' => $answer->outputTokens,
            'cost'          => $this->cost($answer->model, $answer->inputTokens, $answer->outputTokens),
        ]);

        return $answer->data ?? throw new AiUnavailable('The AI could not finish this. Please try again.');
    }

    /** The whole possible cost is set aside first, so people asking at the same moment cannot pass the limit together. */
    private function reserve(User $user, string $feature, float $most): AiRequest
    {
        return DB::transaction(function () use ($user, $feature, $most) {
            $school = Institution::whereKey($user->institution_id)->lockForUpdate()->first();

            if ($school->aiLimit() <= 0) {
                throw new AiUnavailable('Your school has no AI allowance.');
            }
            if ($school->aiUsed() + $most > $school->aiLimit()) {
                throw new AiUnavailable("Your school has used its AI allowance for this month. It starts again on {$this->nextMonth()}.");
            }

            return AiRequest::create(['institution_id' => $school->id, 'user_id' => $user->id, 'feature' => $feature,
                'model' => config('ai.model'), 'status' => 'running', 'cost' => $most]);
        });
    }

    private function nextMonth(): string
    {
        return today()->startOfMonth()->addMonth()->format('j F');
    }

    /** In US dollars. */
    private function cost(string $model, int $input, int $output): float
    {
        $prices = collect(config('ai.prices'));
        $price  = $prices[$model] ?? $prices->sortByDesc('output')->first();

        return ($input * $price['input'] + $output * $price['output']) / 1_000_000;
    }
}
