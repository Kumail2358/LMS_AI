<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ExtracurricularActivity extends Model
{
    use HasFactory;

    protected $table    = 'extracurricular_activities';
    protected $fillable = ['student_id','activity_name','category','role','start_date','end_date','achievement'];
    protected $casts    = ['start_date' => 'date', 'end_date' => 'date'];

    public function student() { return $this->belongsTo(Student::class); }
}
