<?php

namespace App\Models\Concerns;

/** For a question in the bank and for its copy in a quiz. */
trait HasAnswers
{
    /** @return string[] the right answers in words */
    public function rightAnswers(): array
    {
        return $this->type === 'typed' ? $this->answers : $this->inWords($this->answers);
    }

    /** @return string[] an answer in words. Choices are kept as option numbers, and typed answers as text. */
    public function inWords(array|int|string|null $answer): array
    {
        if ($this->type === 'typed') {
            return filled($answer) ? [(string) $answer] : [];
        }

        return array_values(array_intersect_key($this->options, array_flip((array) $answer)));
    }
}
