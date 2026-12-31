<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ParentGuardian extends Model
{
    use HasFactory;

    protected $table = 'parents_guardians';

    protected $fillable = ['user_id','relation','cnic','occupation','emergency_phone'];

    public function user()     { return $this->belongsTo(User::class); }
    public function students() { return $this->belongsToMany(Student::class, 'guardian_student', 'guardian_id', 'student_id')->withPivot('is_primary'); }

    public function getNameAttribute(): string  { return $this->user->name ?? ''; }
    public function getEmailAttribute(): string { return $this->user->email ?? ''; }
}
