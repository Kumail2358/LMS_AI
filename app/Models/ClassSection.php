<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ClassSection extends Model
{
    use BelongsToCampus, HasFactory;

    protected $fillable = ['institution_id','campus_id','grade_level_id','academic_year_id','name','capacity','class_teacher_id'];

    public function institution()  { return $this->belongsTo(Institution::class); }
    public function gradeLevel()   { return $this->belongsTo(GradeLevel::class); }
    public function academicYear() { return $this->belongsTo(AcademicYear::class); }
    public function classTeacher() { return $this->belongsTo(Teacher::class, 'class_teacher_id'); }
    public function courses()      { return $this->hasMany(Course::class); }
    public function enrollments()  { return $this->hasMany(Enrollment::class); }
}
