<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Assignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id','teacher_id','title','description','type',
        'max_marks','passing_marks','due_date','allow_late_submission','online_submission','attachment',
    ];
    protected $attributes = ['online_submission' => true];
    protected $casts = ['due_date' => 'datetime', 'allow_late_submission' => 'boolean', 'online_submission' => 'boolean', 'reminded_at' => 'datetime'];

    protected static function booted(): void
    {
        // A new date deserves a new reminder.
        static::updating(function (Assignment $assignment) {
            if ($assignment->isDirty('due_date')) {
                $assignment->reminded_at = null;
            }
        });
    }

    public function course()      { return $this->belongsTo(Course::class); }
    public function teacher()     { return $this->belongsTo(Teacher::class); }
    public function submissions() { return $this->hasMany(Submission::class); }

    public function submissionByStudent(int $studentId): ?Submission
    {
        return $this->submissions()->where('student_id', $studentId)->first();
    }

    public function isOverdue(): bool
    {
        return $this->due_date && now()->greaterThan($this->due_date);
    }

    /**
     * Where one student stands. Needs the "mySubmission" relation that Student::homework() sets.
     * Work done in a notebook is only "past" after its date, because nobody records it here.
     */
    public function state(): string
    {
        return match (true) {
            $this->mySubmission?->status === 'graded' => 'graded',
            $this->mySubmission !== null              => 'submitted',
            !$this->isOverdue()                       => 'pending',
            $this->online_submission                  => 'overdue',
            default                                   => 'past',
        };
    }
}
