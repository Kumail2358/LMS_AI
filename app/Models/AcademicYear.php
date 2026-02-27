<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AcademicYear extends Model
{
    use HasFactory;

    protected $fillable = ['institution_id','name','start_date','end_date','is_current'];
    protected $casts    = ['start_date'=>'date','end_date'=>'date','is_current'=>'boolean'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function semesters()   { return $this->hasMany(Semester::class); }
    public function classSections(){ return $this->hasMany(ClassSection::class); }
    public function studentRecords(){ return $this->hasMany(StudentRecord::class); }

    public function currentSemester()
    {
        return $this->hasOne(Semester::class)->where('is_current', true);
    }
}
