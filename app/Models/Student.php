<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Collection;

class Student extends Model
{
    use BelongsToCampus, HasFactory;

    protected $fillable = [
        'user_id','institution_id','campus_id','grade_level_id','student_id',
        'admission_date','status','b_form_number','fee_discount_percent','blood_group','medical_notes',
    ];
    protected $casts = ['admission_date' => 'date'];

    public function user()         { return $this->belongsTo(User::class); }
    public function institution()  { return $this->belongsTo(Institution::class); }
    public function gradeLevel()   { return $this->belongsTo(GradeLevel::class); }
    public function enrollments()  { return $this->hasMany(Enrollment::class); }
    public function grades()       { return $this->hasMany(Grade::class); }
    public function submissions()  { return $this->hasMany(Submission::class); }
    public function dailyAttendance() { return $this->hasMany(DailyAttendance::class); }
    public function attendance()   { return $this->hasMany(Attendance::class); }
    public function invoices()     { return $this->hasMany(Invoice::class); }
    public function guardians()    { return $this->belongsToMany(ParentGuardian::class, 'guardian_student', 'student_id', 'guardian_id')->withPivot('is_primary'); }
    public function records()      { return $this->hasMany(StudentRecord::class); }
    public function disciplinaryRecords(){ return $this->hasMany(DisciplinaryRecord::class); }
    public function extracurriculars(){ return $this->hasMany(ExtracurricularActivity::class); }
    public function scholarships() { return $this->belongsToMany(Scholarship::class, 'student_scholarships')->withPivot('awarded_date','expiry_date'); }

    /** Optional fees this student pays, such as transport. */
    public function optionalFees() { return $this->belongsToMany(FeeType::class); }

    public function courses()
    {
        return $this->belongsToMany(Course::class, 'enrollments')->withPivot('status','enrolled_at')
            ->wherePivot('status', '!=', 'dropped');
    }

    /** Homework in all of the student's courses, each with "mySubmission". */
    public function homework(): Collection
    {
        return Assignment::whereIn('course_id', $this->courses()->pluck('courses.id'))
            ->with(['course.subject', 'course.semester', 'submissions' => fn ($q) => $q->where('student_id', $this->id)])
            ->orderBy('due_date')
            ->get()
            ->each(fn (Assignment $assignment) => $assignment->setRelation('mySubmission', $assignment->submissions->first()));
    }

    /** Other children of the same parents, at the same school. */
    public function siblings()
    {
        return self::where('institution_id', $this->institution_id)
            ->whereKeyNot($this->id)
            ->whereHas('guardians', fn ($q) => $q->whereIn('parents_guardians.id', $this->guardians()->select('parents_guardians.id')));
    }

    public function getNameAttribute(): string { return $this->user->name ?? ''; }
    public function getEmailAttribute(): string{ return $this->user->email ?? ''; }
}
