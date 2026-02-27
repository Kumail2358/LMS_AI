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

        $student->load(['user','gradeLevel','institution']);

        $academicYears = AcademicYear::where('institution_id', $student->institution_id)
            ->orderByDesc('start_date')
            ->get();

        // Grades history grouped by semester
        $gradesHistory = Grade::where('student_id', $student->id)
            ->with(['course.subject','semester.academicYear'])
            ->orderByDesc('created_at')
            ->get()
            ->groupBy(fn($g) => $g->semester?->name ?? 'Unknown');

        // Attendance summary per course (current year)
        $attendanceSummary = $this->buildAttendanceSummary($student);

        // Student records per year
        $records = StudentRecord::where('student_id', $student->id)
            ->with('academicYear')
            ->orderByDesc('created_at')
            ->get();

        $currentRecord = $records->first();

        // Disciplinary
        $disciplinary = DisciplinaryRecord::where('student_id', $student->id)
            ->with('reportedBy')
            ->orderByDesc('incident_date')
            ->get();

        // Extracurricular
        $extracurricular = ExtracurricularActivity::where('student_id', $student->id)
            ->orderByDesc('start_date')
            ->get();

        // Scholarships
        $scholarships = $student->scholarships()->get();

        // Fee summary
        $totalFees = $student->invoices()->sum('net_amount');
        $paidFees  = $student->invoices()->where('status','paid')->sum('net_amount');

        return view('student.master-record', compact(
            'student','academicYears','gradesHistory','attendanceSummary',
            'records','currentRecord','disciplinary','extracurricular',
            'scholarships','totalFees','paidFees'
        ));
    }

    /**
     * Admin – update student record summary for a year.
     */
    public function updateRecord(Request $request, Student $student, AcademicYear $year)
    {
        abort_unless(Auth::user()->isAdmin(), 403);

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
        $this->authorize('admin-or-teacher');

        $data = $request->validate([
            'type'                   => 'required|string|max:50',
            'description'            => 'required|string',
            'incident_date'          => 'required|date',
            'action_taken'           => 'nullable|string',
            'is_visible_to_parent'   => 'boolean',
        ]);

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
        $data = $request->validate([
            'activity_name' => 'required|string|max:255',
            'category'      => 'required|string|max:50',
            'role'          => 'nullable|string|max:100',
            'start_date'    => 'required|date',
            'end_date'      => 'nullable|date|after:start_date',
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
        $student->load(['user','gradeLevel','institution','records.academicYear']);

        $gradesHistory = Grade::where('student_id', $student->id)
            ->with(['course.subject','semester'])
            ->get()
            ->groupBy(fn($g) => $g->semester?->name ?? 'Unknown');

        return view('student.master-record-print', compact('student','gradesHistory'));
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function authorizeAccess(Student $student): void
    {
        $user = Auth::user();

        if ($user->isStudent()) {
            abort_unless($user->student?->id === $student->id, 403);
        } elseif ($user->isParent()) {
            $ids = $user->guardian->students()->pluck('students.id');
            abort_unless($ids->contains($student->id), 403);
        } elseif (!$user->isAdmin() && !$user->isTeacher()) {
            abort(403);
        }
    }

    private function buildAttendanceSummary(Student $student): array
    {
        $courses = $student->courses()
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
        })->toArray();
    }
}
