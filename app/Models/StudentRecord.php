<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class StudentRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id','academic_year_id','gpa','cumulative_gpa','attendance_percentage',
        'total_credits','earned_credits','total_fees','paid_fees','class_rank',
        'conduct_remarks','awards',
    ];
    protected $casts = ['awards' => 'array'];

    public function student()      { return $this->belongsTo(Student::class); }
    public function academicYear() { return $this->belongsTo(AcademicYear::class); }
}
