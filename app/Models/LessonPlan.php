<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How to teach one topic, with slides for the class. AI writes it, and it can be used once a teacher has checked it. */
class LessonPlan extends Model
{
    public const MAX_STEPS  = 12;
    public const MAX_SLIDES = 15;

    protected $fillable = ['subject_id', 'grade_level_id', 'syllabus_topic_id', 'title', 'minutes', 'content', 'created_by', 'checked_by', 'checked_at'];
    protected $casts    = ['minutes' => 'integer', 'content' => 'array', 'checked_at' => 'datetime'];

    public function subject()    { return $this->belongsTo(Subject::class); }
    public function gradeLevel() { return $this->belongsTo(GradeLevel::class); }
    public function topic()      { return $this->belongsTo(SyllabusTopic::class, 'syllabus_topic_id'); }
    public function author()     { return $this->belongsTo(User::class, 'created_by'); }
    public function checker()    { return $this->belongsTo(User::class, 'checked_by'); }

    /**
     * The one shape of "content", from the form or from AI: no empty lines, steps or slides.
     *
     * @return array{goals: string[], materials: string[], steps: array<int, array{title: string, minutes: int, text: string}>, homework: string, slides: array<int, array{title: string, points: string[], notes: string}>}
     */
    public static function tidy(array $input): array
    {
        $text  = fn ($value) => trim((string) $value);
        $lines = fn ($value) => collect(is_array($value) ? $value : preg_split('/\R/u', (string) $value))->map($text)->filter(fn (string $line) => $line !== '')->values()->all();

        return [
            'goals'     => $lines($input['goals'] ?? []),
            'materials' => $lines($input['materials'] ?? []),
            'steps'     => collect($input['steps'] ?? [])
                ->map(fn (array $step) => ['title' => $text($step['title'] ?? ''), 'minutes' => max(0, (int) ($step['minutes'] ?? 0)), 'text' => $text($step['text'] ?? '')])
                ->filter(fn (array $step) => $step['title'] !== '' || $step['text'] !== '')->values()->all(),
            'homework'  => $text($input['homework'] ?? ''),
            'slides'    => collect($input['slides'] ?? [])
                ->map(fn (array $slide) => ['title' => $text($slide['title'] ?? ''), 'points' => $lines($slide['points'] ?? []), 'notes' => $text($slide['notes'] ?? '')])
                ->filter(fn (array $slide) => $slide['title'] !== '' || $slide['points'])->values()->all(),
        ];
    }

    public function stepMinutes(): int
    {
        return array_sum(array_column($this->content['steps'], 'minutes'));
    }
}
