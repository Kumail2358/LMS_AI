<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Teacher extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id','institution_id','department_id','employee_id',
        'qualification','specialization','joining_date','employment_type',
    ];
    protected $casts = ['joining_date' => 'date'];

    public function user()       { return $this->belongsTo(User::class); }
    public function institution(){ return $this->belongsTo(Institution::class); }
    public function department() { return $this->belongsTo(Department::class); }
    public function courses()    { return $this->hasMany(Course::class); }
    public function assignments(){ return $this->hasMany(Assignment::class); }
    public function classSections(){ return $this->hasMany(ClassSection::class, 'class_teacher_id'); }

    /** Teachers who work at a campus, including those who work at every campus. */
    public function scopeWorkingAt($query, ?int $campusId)
    {
        return $query->when($campusId, fn ($q) => $q->whereHas('user', fn ($q) => $q
            ->where(fn ($q) => $q->whereNull('campus_id')->orWhere('campus_id', $campusId))));
    }

    public function getNameAttribute(): string
    {
        return $this->user->name ?? '';
    }

    public function getEmailAttribute(): string
    {
        return $this->user->email ?? '';
    }
}
