<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Enrollment extends Model
{
    use HasFactory;

    protected $fillable = ['student_id','course_id','class_section_id','status','enrolled_at'];
    protected $casts    = ['enrolled_at' => 'date'];

    public function student()      { return $this->belongsTo(Student::class); }
    public function course()       { return $this->belongsTo(Course::class); }
    public function classSection() { return $this->belongsTo(ClassSection::class); }
}
