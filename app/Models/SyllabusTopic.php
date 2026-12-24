<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One thing to teach in a subject of a class, such as "Adding fractions" in Class 7 Mathematics. */
class SyllabusTopic extends Model
{
    protected $fillable = ['subject_id', 'grade_level_id', 'chapter', 'title', 'position'];
    protected $casts    = ['position' => 'integer'];

    public function subject()    { return $this->belongsTo(Subject::class); }
    public function gradeLevel() { return $this->belongsTo(GradeLevel::class); }
    public function coverage()   { return $this->hasMany(CoveredTopic::class); }

    /** The syllabus of a subject in a class, in teaching order. */
    public function scopeSyllabus($query, int $subjectId, ?int $gradeLevelId): void
    {
        $query->where('subject_id', $subjectId)->where('grade_level_id', $gradeLevelId)->orderBy('position')->orderBy('id');
    }
}
