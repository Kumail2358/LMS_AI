<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Course extends Model
{
    use HasFactory;

    protected $fillable = ['subject_id','class_section_id','teacher_id','semester_id','room','schedule'];
    protected $casts    = ['schedule' => 'array'];

    public function subject()      { return $this->belongsTo(Subject::class); }
    public function classSection() { return $this->belongsTo(ClassSection::class); }
    public function teacher()      { return $this->belongsTo(Teacher::class); }
    public function semester()     { return $this->belongsTo(Semester::class); }
    public function enrollments()  { return $this->hasMany(Enrollment::class); }
    public function lessons()      { return $this->hasMany(Lesson::class); }
    public function assignments()  { return $this->hasMany(Assignment::class); }
    public function diaryEntries() { return $this->hasMany(DiaryEntry::class); }
    public function quizzes()      { return $this->hasMany(Quiz::class); }
    public function weeklyPlans()  { return $this->hasMany(WeeklyPlan::class); }
    public function grades()       { return $this->hasMany(Grade::class); }
    public function attendance()   { return $this->hasMany(Attendance::class); }

    public function students()
    {
        return $this->belongsToMany(Student::class, 'enrollments')->withPivot('status','enrolled_at')
            ->wherePivot('status', '!=', 'dropped');
    }

    /** This term's courses: all in reach for staff who manage academics, or a teacher's own. */
    public function scopeForStaffOrTeacher($query, User $user): void
    {
        $query->whereHas('semester', fn ($q) => $q->where('is_current', true))
            ->when($user->can('academics.manage'),
                fn ($q) => $q->whereHas('classSection', fn ($q) => $q->forStaff($user)),
                fn ($q) => $q->where('teacher_id', $user->teacher?->id ?? 0));
    }

    public function getNameAttribute(): string
    {
        return $this->subject->name ?? '';
    }
}
