<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Campus extends Model
{
    protected $table = 'campuses';

    protected $fillable = ['institution_id', 'name', 'address', 'phone'];

    public function institution() { return $this->belongsTo(Institution::class); }
    public function students()    { return $this->hasMany(Student::class); }
    public function staff()       { return $this->hasMany(User::class); }
}
