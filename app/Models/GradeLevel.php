<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class GradeLevel extends Model
{
    use HasFactory;

    protected $fillable = ['institution_id','name','order'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function students()    { return $this->hasMany(Student::class); }
    public function classSections(){ return $this->hasMany(ClassSection::class); }
    public function admissions()  { return $this->hasMany(Admission::class); }
}
