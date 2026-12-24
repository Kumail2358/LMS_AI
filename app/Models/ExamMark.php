<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A student's marks in one paper. Empty marks mean the student was absent. */
class ExamMark extends Model
{
    protected $fillable = ['exam_paper_id', 'student_id', 'marks', 'entered_by'];
    protected $casts    = ['marks' => 'float'];

    public function paper()   { return $this->belongsTo(ExamPaper::class, 'exam_paper_id'); }
    public function student() { return $this->belongsTo(Student::class); }
}
