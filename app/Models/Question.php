<?php

namespace App\Models;

use App\Models\Concerns\HasAnswers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** A question in the bank of one subject in one class. */
class Question extends Model
{
    use HasAnswers;

    public const TYPES        = ['one' => 'One right answer', 'many' => 'Several right answers', 'typed' => 'Typed answer'];
    public const DIFFICULTIES = ['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'];
    public const MAX_OPTIONS  = 6;

    protected $attributes = ['type' => 'one', 'difficulty' => 'medium', 'marks' => 1, 'answers' => '[]'];
    protected $fillable   = ['subject_id', 'grade_level_id', 'syllabus_topic_id', 'difficulty', 'type', 'text', 'options', 'answers', 'explanation', 'marks', 'created_by'];
    protected $casts      = ['options' => 'array', 'answers' => 'array', 'marks' => 'float'];

    public function subject()    { return $this->belongsTo(Subject::class); }
    public function gradeLevel() { return $this->belongsTo(GradeLevel::class); }
    public function topic()      { return $this->belongsTo(SyllabusTopic::class, 'syllabus_topic_id'); }

    /** Narrowed by ?topic=, ?difficulty= and ?search= */
    public function scopeFiltered($query, Request $request): void
    {
        $query->when($request->integer('topic'), fn ($q, $topic) => $q->where('syllabus_topic_id', $topic))
            ->when($request->string('difficulty')->toString(), fn ($q, $difficulty) => $q->where('difficulty', $difficulty))
            ->when($request->string('search')->trim()->toString(), fn ($q, $search) => $q->where('text', 'like', '%' . addcslashes($search, '%_\\') . '%'));
    }

    public function scopeBank($query, int $subjectId, ?int $gradeLevelId): void
    {
        $query->where('subject_id', $subjectId)->where('grade_level_id', $gradeLevelId);
    }
}
