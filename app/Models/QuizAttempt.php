<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One student's go at a quiz. */
class QuizAttempt extends Model
{
    /** Answers sent when the clock reaches zero still need time to arrive. */
    public const GRACE_SECONDS = 30;

    protected $fillable = ['quiz_id', 'student_id', 'started_at', 'ends_at'];
    protected $casts    = ['started_at' => 'datetime', 'ends_at' => 'datetime', 'submitted_at' => 'datetime', 'answers' => 'array', 'marks' => 'array', 'score' => 'float'];

    public function quiz()    { return $this->belongsTo(Quiz::class); }
    public function student() { return $this->belongsTo(Student::class); }

    public function takesAnswers(): bool
    {
        return !$this->submitted_at && now()->lte($this->ends_at->copy()->addSeconds(self::GRACE_SECONDS));
    }

    /** Keep the answers so far. Does nothing once the time is over or the work is handed in. */
    public function keep(array $answers): void
    {
        $this->locked(function (self $attempt) use ($answers) {
            if ($attempt->takesAnswers()) {
                $attempt->answers = $this->quiz->questions->mapWithKeys(fn (QuizQuestion $question) => [$question->id => $question->clean($answers[$question->id] ?? null)])
                    ->filter(fn ($answer) => $answer !== null)->all();
                $attempt->save();
            }
        });
    }

    /** Hand the work in and mark it. */
    public function finish(): void
    {
        $this->locked(function (self $attempt) {
            if (!$attempt->submitted_at) {
                $attempt->submitted_at = now()->min($attempt->ends_at);
                $attempt->setMarks($this->quiz->questions->mapWithKeys(fn (QuizQuestion $question) => [$question->id => $question->marksFor($attempt->answers[$question->id] ?? null)])->all());
            }
        });
    }

    /** @param array<int, float> $marks by quiz question id */
    public function setMarks(array $marks): void
    {
        $this->marks = $marks;
        $this->score = array_sum($marks);
        $this->save();
    }

    /** The questions as this student sees them. The order differs between students but not between visits. */
    public function questions(): Collection
    {
        return $this->quiz->shuffle ? $this->quiz->questions->sortBy(fn (QuizQuestion $question) => md5("{$this->id}.{$question->id}"))->values() : $this->quiz->questions;
    }

    /** @return array<int, string> options by their number in the question */
    public function options(QuizQuestion $question): array
    {
        $options = $question->options ?? [];
        if ($this->quiz->shuffle) {
            uksort($options, fn (int $a, int $b) => md5("{$this->id}.{$question->id}.{$a}") <=> md5("{$this->id}.{$question->id}.{$b}"));
        }

        return $options;
    }

    private function locked(callable $change): void
    {
        DB::transaction(function () use ($change) {
            $attempt = self::whereKey($this->id)->lockForUpdate()->first();
            if ($attempt) {
                $change($attempt);
                $this->setRawAttributes($attempt->getAttributes(), true);
            }
        });
    }
}
