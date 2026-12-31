<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ClassSection extends Model
{
    use BelongsToCampus, HasFactory;

    protected $fillable = ['institution_id','campus_id','grade_level_id','academic_year_id','name','capacity','class_teacher_id'];

    public function institution()  { return $this->belongsTo(Institution::class); }
    public function gradeLevel()   { return $this->belongsTo(GradeLevel::class); }
    public function academicYear() { return $this->belongsTo(AcademicYear::class); }
    public function classTeacher() { return $this->belongsTo(Teacher::class, 'class_teacher_id'); }
    public function courses()      { return $this->hasMany(Course::class); }
    public function enrollments()  { return $this->hasMany(Enrollment::class); }

    /** The class teacher, and office staff who manage attendance. */
    public function registerIsKeptBy(User $user): bool
    {
        return ($user->can('attendance.manage') && $this->isInScopeOf($user))
            || ($user->teacher && $this->class_teacher_id === $user->teacher->id);
    }

    /** The days a register can be marked for. */
    public function registerDateRules(): array
    {
        $year = $this->academicYear;

        return ['date', 'before_or_equal:today', 'after_or_equal:' . $year->start_date->toDateString(), 'before_or_equal:' . $year->end_date->toDateString()];
    }

    public function activeStudentIds(): Collection
    {
        return $this->enrollments()->where('status', 'active')->distinct()->pluck('student_id');
    }

    /** Students already placed in any section of the same academic year. */
    public function studentIdsInYear(): Collection
    {
        return Enrollment::where('status', 'active')
            ->whereHas('classSection', fn ($q) => $q->where('academic_year_id', $this->academic_year_id))
            ->distinct()
            ->pluck('student_id');
    }

    /** Give students a place here, in every course the section takes. Call it inside a transaction. */
    public function addStudents(Collection $studentIds): void
    {
        // Locked so two people adding students at once cannot overfill the section.
        self::whereKey($this->id)->lockForUpdate()->first();

        $courseIds = $this->courses()->pluck('id');

        if ($this->activeStudentIds()->count() + $studentIds->count() > $this->capacity) {
            throw ValidationException::withMessages(['student_ids' => "This section holds {$this->capacity} students."]);
        }

        $this->enrol($studentIds, $courseIds);
    }

    public function enrol(Collection $studentIds, Collection $courseIds): void
    {
        foreach ($studentIds as $studentId) {
            // Before the section has courses a student only has a place in it. Adding a course enrols them.
            foreach ($courseIds->isEmpty() ? [null] : $courseIds as $courseId) {
                Enrollment::updateOrCreate(
                    ['student_id' => $studentId, 'course_id' => $courseId] + ($courseId ? [] : ['class_section_id' => $this->id]),
                    ['class_section_id' => $this->id, 'status' => 'active', 'enrolled_at' => today()]
                );
            }
        }
    }
}
