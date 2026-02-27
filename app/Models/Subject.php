<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Subject extends Model
{
    use HasFactory;

    protected $fillable = ['institution_id','department_id','name','code','description','credit_hours','icon'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function department()  { return $this->belongsTo(Department::class); }
    public function courses()     { return $this->hasMany(Course::class); }
}
