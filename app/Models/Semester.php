<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Semester extends Model
{
    use HasFactory;

    protected $fillable = ['academic_year_id','name','term','start_date','end_date','is_current'];
    protected $casts    = ['start_date'=>'date','end_date'=>'date','is_current'=>'boolean'];

    public function academicYear() { return $this->belongsTo(AcademicYear::class); }
    public function courses()      { return $this->hasMany(Course::class); }
    public function grades()       { return $this->hasMany(Grade::class); }
}
