<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** One subject's paper for one grade. */
class ExamPaper extends Model
{
    protected $fillable = ['exam_id', 'grade_level_id', 'subject_id', 'total_marks', 'pass_marks', 'date', 'starts_at', 'ends_at', 'room'];
    protected $casts    = ['date' => 'date', 'total_marks' => 'float', 'pass_marks' => 'float'];

    public function exam()       { return $this->belongsTo(Exam::class); }
    public function gradeLevel() { return $this->belongsTo(GradeLevel::class); }
    public function subject()    { return $this->belongsTo(Subject::class); }
    public function marks()      { return $this->hasMany(ExamMark::class); }

    /** The courses in which a class section studies this paper's subject. */
    public function courses(ClassSection $section)
    {
        return Course::where('class_section_id', $section->id)->where('subject_id', $this->subject_id);
    }

    /** @return Collection<int, int> ids of the students in a section who sit this paper */
    public function studentIds(ClassSection $section): Collection
    {
        return Enrollment::whereIn('course_id', $this->courses($section)->select('id'))->where('status', '!=', 'dropped')->distinct()->pluck('student_id');
    }
}
