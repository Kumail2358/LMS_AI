<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** A timed test that a course's students take on the website. */
class Quiz extends Model
{
    public const MAX_QUESTIONS = 100;

    protected $attributes = ['shuffle' => true];
    protected $fillable   = ['course_id', 'title', 'instructions', 'opens_at', 'closes_at', 'minutes', 'shuffle'];
    protected $casts      = ['opens_at' => 'datetime', 'closes_at' => 'datetime', 'published_at' => 'datetime', 'minutes' => 'integer', 'shuffle' => 'boolean'];

    public function course()    { return $this->belongsTo(Course::class); }
    public function questions() { return $this->hasMany(QuizQuestion::class)->orderBy('position'); }
    public function attempts()  { return $this->hasMany(QuizAttempt::class); }

    public function isOpen(): bool
    {
        return $this->published_at && now()->betweenIncluded($this->opens_at, $this->closes_at);
    }

    public function hasClosed(): bool
    {
        return now()->gt($this->closes_at);
    }

    /** Answers stay hidden while a classmate may still be working. */
    public function showsAnswers(): bool
    {
        return $this->hasClosed() && !$this->attempts()->whereNull('submitted_at')->where('ends_at', '>', now())->exists();
    }

    public function total(): float
    {
        return (float) $this->questions->sum('marks');
    }

    /** Mark the work of students who ran out of time without pressing Finish. */
    public function finishExpired(): void
    {
        $this->attempts()->whereNull('submitted_at')->where('ends_at', '<', now()->subSeconds(QuizAttempt::GRACE_SECONDS))->get()
            ->each(fn (QuizAttempt $attempt) => $attempt->finish());
    }

    /** Run a change to the questions, unless a student has started. */
    public function changeQuestions(callable $change): bool
    {
        return DB::transaction(function () use ($change) {
            self::whereKey($this->id)->lockForUpdate()->first();
            if ($this->attempts()->exists()) {
                return false;
            }
            $change();

            return true;
        });
    }
}
