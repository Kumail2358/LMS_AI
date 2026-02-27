<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Assignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id','teacher_id','title','description','type',
        'max_marks','passing_marks','due_date','allow_late_submission','attachment',
    ];
    protected $casts = ['due_date' => 'datetime', 'allow_late_submission' => 'boolean'];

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
}
