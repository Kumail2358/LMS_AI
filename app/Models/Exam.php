<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** An exam term, such as "First Term", for the whole school. */
class Exam extends Model
{
    protected $fillable = ['institution_id', 'academic_year_id', 'name', 'date_sheet_published_at', 'results_published_at'];
    protected $casts    = ['date_sheet_published_at' => 'datetime', 'results_published_at' => 'datetime'];

    public function academicYear() { return $this->belongsTo(AcademicYear::class); }
    public function papers()       { return $this->hasMany(ExamPaper::class); }

    /** Classes of this exam's year that take the subject of a paper. */
    public function sections(): Builder
    {
        return ClassSection::where('academic_year_id', $this->academic_year_id)
            ->whereIn('grade_level_id', $this->papers()->select('grade_level_id'));
    }
}
