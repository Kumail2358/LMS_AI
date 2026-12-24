<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\DisciplinaryRecord;
use App\Models\ExtracurricularActivity;
use App\Models\Grade;
use App\Models\Student;
use App\Models\StudentRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StudentRecordController extends Controller
{
    /**
     * Display student's complete digital master record.
     */
    public function show(Student $student)
    {
        $this->authorizeAccess($student);

        return view('student.master-record', $this->recordData($student) + [
            'canEdit'           => Auth::user()->isAdmin() || Auth::user()->isTeacher(),
            'attendanceSummary' => $this->buildAttendanceSummary($student),
            'scholarships'      => $student->scholarships()->get(),
        ]);
    }

    /**
     * Admin – update student record summary for a year.
     */
    public function updateRecord(Request $request, Student $student, AcademicYear $year)
    {
        abort_unless(Auth::user()->isAdmin(), 403);
        $this->authorizeAccess($student);
        abort_unless($year->institution_id === $student->institution_id, 404);

        $data = $request->validate([
            'gpa'                   => 'nullable|numeric|min:0|max:4',
            'cumulative_gpa'        => 'nullable|numeric|min:0|max:4',
            'attendance_percentage' => 'nullable|integer|min:0|max:100',
            'total_credits'         => 'nullable|integer|min:0',
            'earned_credits'        => 'nullable|integer|min:0',
            'class_rank'            => 'nullable|string|max:50',
            'conduct_remarks'       => 'nullable|string|max:1000',
            'awards'                => 'nullable|array',
        ]);

        $fee_data = [
            'total_fees' => $student->invoices()->whereHas('academicYear', fn($q) => $q->where('id', $year->id))->sum('net_amount'),
            'paid_fees'  => $student->invoices()->whereHas('academicYear', fn($q) => $q->where('id', $year->id))->where('status', 'paid')->sum('net_amount'),
        ];

        StudentRecord::updateOrCreate(
            ['student_id' => $student->id, 'academic_year_id' => $year->id],
            array_merge($data, $fee_data)
        );

        return back()->with('success', 'Student record updated.');
    }

    /**
     * Add a disciplinary record.
     */
    public function addDisciplinary(Request $request, Student $student)
    {
        $this->authorizeAccess($student);

        $data = $request->validate([
            'type'                   => 'required|string|max:50',
            'description'            => 'required|string',
            'incident_date'          => 'required|date|before_or_equal:today',
            'action_taken'           => 'nullable|string',
            'is_visible_to_parent'   => 'boolean',
        ]);

        // An unticked box is not sent, so read it explicitly.
        $data['is_visible_to_parent'] = $request->boolean('is_visible_to_parent');

        DisciplinaryRecord::create(array_merge($data, [
            'student_id'  => $student->id,
            'reported_by' => Auth::id(),
        ]));

        return back()->with('success', 'Disciplinary record added.');
    }

    /**
     * Add an extracurricular activity.
     */
    public function addExtracurricular(Request $request, Student $student)
    {
        $this->authorizeAccess($student);

        $data = $request->validate([
            'activity_name' => 'required|string|max:255',
            'category'      => 'required|string|max:50',
            'role'          => 'nullable|string|max:100',
            'start_date'    => 'required|date',
            'end_date'      => 'nullable|date|after_or_equal:start_date',
            'achievement'   => 'nullable|string|max:500',
        ]);

        ExtracurricularActivity::create(array_merge($data, ['student_id' => $student->id]));

        return back()->with('success', 'Activity added.');
    }

    /**
     * Download / print student record as printable view
     */
    public function print(Student $student)
    {
        $this->authorizeAccess($student);

        return view('student.master-record-print', $this->recordData($student));
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    /** Everything the on-screen and printed records share. */
    private function recordData(Student $student): array
    {
        $student->load(['user', 'gradeLevel', 'institution', 'guardians.user']);

        $isStaff = Auth::user()->isAdmin() || Auth::user()->isTeacher();

        $grades = Grade::where('student_id', $student->id)
            ->with(['course.subject', 'course.teacher.user', 'semester'])
            ->latest()
            ->get();

        return [
            'student'         => $student,
            'classSection'    => $student->enrollments()->where('status', 'active')->latest('id')->first()?->classSection,
            'gradesHistory'   => $grades->groupBy(fn ($g) => $g->semester?->name ?? 'Unknown'),
            'gpa'             => $grades->avg('gpa'),
            'currentRecord'   => StudentRecord::where('student_id', $student->id)->latest()->first(),
            'disciplinary'    => DisciplinaryRecord::where('student_id', $student->id)
                ->when(!$isStaff, fn ($q) => $q->where('is_visible_to_parent', true))
                ->with('reportedBy')
                ->orderByDesc('incident_date')
                ->get(),
            'extracurricular' => ExtracurricularActivity::where('student_id', $student->id)
                ->orderByDesc('start_date')
                ->get(),
        ];
    }

    private function authorizeAccess(Student $student): void
    {
        $user = Auth::user();

        if ($user->isStudent()) {
            abort_unless($user->student?->id === $student->id, 403);
        } elseif ($user->isParent()) {
            $ids = $user->guardian?->students()->pluck('students.id');
            abort_unless($ids?->contains($student->id), 403);
        } elseif ($user->isAdmin() || $user->isTeacher()) {
            $this->ensureSameInstitution($student->institution_id);
        } else {
            abort(403);
        }
    }

    private function buildAttendanceSummary(Student $student): array
    {
        $courses = $student->courses()
            ->with('subject')
            ->whereHas('semester', fn($q) => $q->where('is_current', true))
            ->get();

        return $courses->map(function ($course) use ($student) {
            $records = Attendance::where('student_id', $student->id)->where('course_id', $course->id)->get();
            $total   = $records->count();
            $present = $records->whereIn('status', ['present','late'])->count();

            return [
                'course'  => $course,
                'total'   => $total,
                'present' => $present,
                'rate'    => $total > 0 ? round($present / $total * 100) : 0,
            ];
        })->all();
    }
}
