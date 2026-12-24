<?php

namespace App\Models;

use App\Models\Concerns\HasAnswers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A question as it stands in one quiz. */
class QuizQuestion extends Model
{
    use HasAnswers;

    protected $fillable = ['quiz_id', 'question_id', 'position', 'type', 'text', 'options', 'answers', 'explanation', 'marks'];
    protected $casts    = ['options' => 'array', 'answers' => 'array', 'marks' => 'float', 'position' => 'integer'];

    /** What a student sent, reduced to something this question can take. */
    public function clean(mixed $answer): array|int|string|null
    {
        if ($this->type === 'typed') {
            return is_string($answer) && filled($answer) ? Str::limit(trim($answer), 500, '') : null;
        }

        $chosen = collect(is_array($answer) ? $answer : [$answer])
            ->filter(fn ($number) => is_numeric($number) && isset($this->options[(int) $number]))
            ->map(fn ($number) => (int) $number)->unique()->sort()->values()->all();

        return $this->type === 'many' ? ($chosen ?: null) : ($chosen[0] ?? null);
    }

    /** Full marks for a right answer and none for any other. */
    public function marksFor(array|int|string|null $answer): float
    {
        $right = match ($this->type) {
            'typed' => $answer !== null && collect($this->answers)->contains(fn (string $accepted) => self::isSame($accepted, $answer)),
            default => $answer !== null && collect($answer)->sort()->values()->all() === collect($this->answers)->sort()->values()->all(),
        };

        return $right ? $this->marks : 0;
    }

    /** Capital letters and extra spaces do not matter, and 0.50 is the same as .5 */
    private static function isSame(string $accepted, string $answer): bool
    {
        [$accepted, $answer] = array_map(fn (string $text) => mb_strtolower(Str::squish($text)), [$accepted, $answer]);
        [$a, $b]             = array_map(fn (string $text) => str_replace(',', '', $text), [$accepted, $answer]);

        return $accepted === $answer || (is_numeric($a) && is_numeric($b) && abs($a - $b) < 1e-9);
    }
}
