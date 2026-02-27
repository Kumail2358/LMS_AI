<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Department extends Model
{
    use HasFactory;

    protected $fillable = ['institution_id','name','code','head_name'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function subjects()    { return $this->hasMany(Subject::class); }
    public function teachers()    { return $this->hasMany(Teacher::class); }
}
