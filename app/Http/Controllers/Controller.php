<?php

namespace App\Http\Controllers;

use App\Models\Admission;
use App\Models\Campus;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

abstract class Controller
{
    /** File types accepted for uploads that are served back from the public disk. */
    protected const UPLOAD_MIMES = 'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,txt,jpg,jpeg,png,zip';

    /** Abort unless the record belongs to the signed-in user's institution. */
    protected function ensureSameInstitution(?int $institutionId): void
    {
        abort_unless($institutionId !== null && $institutionId === Auth::user()->institution_id, 403);
    }

    /** Abort unless the record is in the signed-in staff member's school and campus. */
    protected function ensureInScope(Student|ClassSection|Invoice|Admission $record): void
    {
        abort_unless($record->isInScopeOf(Auth::user()), 403);
    }

    /** Like existsInInstitution, for tables whose rows belong to a campus. */
    protected function existsInScope(string $table): Exists
    {
        $rule = $this->existsInInstitution($table);

        return Auth::user()->campus_id ? $rule->where('campus_id', Auth::user()->campus_id) : $rule;
    }

    /**
     * The signed-in student, or the parent's child picked with ?student=.
     *
     * @return array{Collection<int, Student>, ?Student} everyone to pick from, and the one picked
     */
    protected function chosenStudent(Request $request): array
    {
        $user     = Auth::user();
        $children = $user->isParent() ? ($user->guardian?->students()->with('user')->get() ?? collect()) : collect([$user->student])->filter();

        return [$children, $children->firstWhere('id', (int) $request->query('student')) ?? $children->first()];
    }

    protected function teachesCourse(Course $course): bool
    {
        return Auth::user()->teacher !== null && $course->teacher_id === Auth::user()->teacher->id;
    }

    /** The course's teacher, and office staff of its campus who manage academics. */
    protected function canReadCourse(Course $course): bool
    {
        return $this->teachesCourse($course) || (Auth::user()->can('academics.manage') && $course->classSection->isInScopeOf(Auth::user()));
    }

    /** Abort unless the user teaches the subject in that class this term, or manages academics at the school. */
    protected function ensureTeaches(Subject $subject, GradeLevel $gradeLevel): void
    {
        $user = Auth::user();
        $this->ensureSameInstitution($subject->institution_id);
        $this->ensureSameInstitution($gradeLevel->institution_id);

        abort_unless($user->can('academics.manage') || ($user->teacher && Course::where('teacher_id', $user->teacher->id)
            ->where('subject_id', $subject->id)
            ->whereHas('semester', fn ($q) => $q->where('is_current', true))
            ->whereHas('classSection', fn ($q) => $q->where('grade_level_id', $gradeLevel->id))->exists()), 403);
    }

    /** Campuses the signed-in staff member may pick from. */
    protected function campuses(): Collection
    {
        return Campus::where('institution_id', Auth::user()->institution_id)
            ->when(Auth::user()->campus_id, fn ($q, $id) => $q->whereKey($id))
            ->orderBy('id')
            ->get();
    }

    protected function ensureTeacherWorksAt(?int $teacherId, int $campusId, string $field): void
    {
        if ($teacherId && !Teacher::workingAt($campusId)->whereKey($teacherId)->exists()) {
            throw ValidationException::withMessages([$field => 'This teacher works at another campus.']);
        }
    }

    /** An "exists" rule that only accepts rows from the signed-in user's institution. */
    protected function existsInInstitution(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('institution_id', Auth::user()->institution_id);
    }
}
