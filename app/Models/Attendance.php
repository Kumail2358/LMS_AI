<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Attendance extends Model
{
    use HasFactory;

    protected $table    = 'attendance';
    protected $fillable = ['student_id','course_id','date','status','remarks','recorded_by'];
    protected $casts    = ['date' => 'date'];

    public function student()    { return $this->belongsTo(Student::class); }
    public function course()     { return $this->belongsTo(Course::class); }
    public function recordedBy() { return $this->belongsTo(User::class, 'recorded_by'); }
}
