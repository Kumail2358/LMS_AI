<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Grade extends Model
{
    use HasFactory;

    protected $fillable = ['student_id','course_id','semester_id','marks','gpa','letter_grade','status','remarks'];

    public function student()  { return $this->belongsTo(Student::class); }
    public function course()   { return $this->belongsTo(Course::class); }
    public function semester() { return $this->belongsTo(Semester::class); }

    /**
     * Auto-compute letter grade from marks percentage.
     */
    public static function computeLetterGrade(float $percentage): string
    {
        return match(true) {
            $percentage >= 90 => 'A+',
            $percentage >= 85 => 'A',
            $percentage >= 80 => 'A-',
            $percentage >= 75 => 'B+',
            $percentage >= 70 => 'B',
            $percentage >= 65 => 'B-',
            $percentage >= 60 => 'C+',
            $percentage >= 55 => 'C',
            $percentage >= 50 => 'D',
            default           => 'F',
        };
    }
}
