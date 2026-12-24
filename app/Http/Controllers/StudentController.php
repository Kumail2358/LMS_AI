<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Attendance;
use App\Models\Grade;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Submission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StudentController extends Controller
{
    // ── Academic Progress ──────────────────────────────────────────────────────

    public function academicProgress()
    {
        $student  = $this->getStudent();
        $semester = $this->currentSemester($student);
        $courses  = $this->currentCourses($student)->with(['subject', 'teacher.user', 'classSection', 'assignments'])->get();

        $grades = Grade::where('student_id', $student->id)
            ->whereIn('course_id', $courses->pluck('id'))
            ->get()
            ->keyBy('course_id');

        $submitted = Submission::where('student_id', $student->id)
            ->whereIn('status', ['submitted', 'graded'])
            ->pluck('assignment_id');

        $attendance = Attendance::where('student_id', $student->id)
            ->whereIn('course_id', $courses->pluck('id'))
            ->get()
            ->groupBy('course_id');

        $courseProgress = $courses->map(function ($course) use ($grades, $submitted, $attendance) {
            $records = $attendance[$course->id] ?? collect();

            return [
                'course'          => $course,
                'grade'           => $grades[$course->id] ?? null,
                'assignments'     => $course->assignments->count(),
                'submitted'       => $course->assignments->whereIn('id', $submitted)->count(),
                'attendance_rate' => $records->isEmpty()
                    ? null
                    : round($records->whereIn('status', ['present', 'late'])->count() / $records->count() * 100),
            ];
        });

        $gpa = $grades->avg('gpa');

        return view('student.academic-progress', compact('student', 'semester', 'courseProgress', 'gpa'));
    }

    // ── Assignments & Submissions ──────────────────────────────────────────────

    public function assignments(Request $request)
    {
        $student = $this->getStudent();

        $assignments = Assignment::whereIn('course_id', $student->courses()->pluck('courses.id'))
            ->with(['course.subject', 'submissions' => fn ($q) => $q->where('student_id', $student->id)])
            ->orderBy('due_date')
            ->get()
            ->each(fn (Assignment $a) => $a->setRelation('mySubmission', $a->submissions->first()));

        $filter = $request->query('filter', 'all');
        if (in_array($filter, ['pending', 'submitted', 'graded'], true)) {
            $assignments = $assignments->filter(
                fn (Assignment $a) => ($a->mySubmission?->status ?? 'pending') === $filter
            );
        }

        return view('student.assignments', compact('student', 'assignments'));
    }

    public function submitAssignment(Request $request, Assignment $assignment)
    {
        $student = $this->getStudent();
        abort_unless($student->courses()->whereKey($assignment->course_id)->exists(), 403);

        $request->validate([
            'content'    => 'nullable|required_without:attachment|string',
            'attachment' => ['nullable', 'file', 'max:10240', self::UPLOAD_MIMES],
        ], [
            'content.required_without' => 'Write an answer or attach a file.',
        ]);

        if ($assignment->submissionByStudent($student->id)?->status === 'graded') {
            return back()->withErrors(['assignment' => 'This assignment has already been marked.']);
        }

        $isLate = $assignment->isOverdue();

        if ($isLate && !$assignment->allow_late_submission) {
            return back()->withErrors(['assignment' => 'Late submissions are not allowed for this assignment.']);
        }

        $data = [
            'content'      => $request->input('content'),
            'submitted_at' => now(),
            'is_late'      => $isLate,
            'status'       => 'submitted',
        ];

        if ($request->hasFile('attachment')) {
            $data['attachment'] = $request->file('attachment')->store("submissions/{$assignment->id}", 'public');
        }

        Submission::updateOrCreate(
            ['assignment_id' => $assignment->id, 'student_id' => $student->id],
            $data
        );

        return back()->with('success', 'Assignment submitted successfully.');
    }

    // ── Attendance ─────────────────────────────────────────────────────────────

    public function attendance()
    {
        $student = $this->getStudent();
        $courses = $this->currentCourses($student)->with('subject')->get();

        $attendanceRecords = Attendance::where('student_id', $student->id)
            ->whereIn('course_id', $courses->pluck('id'))
            ->with('course.subject')
            ->orderByDesc('date')
            ->get();

        return view('student.attendance', compact('student', 'courses', 'attendanceRecords'));
    }

    // ── Grades ─────────────────────────────────────────────────────────────────

    public function grades()
    {
        $student  = $this->getStudent();
        $semester = $this->currentSemester($student);

        $grades = Grade::where('student_id', $student->id)
            ->with(['course.subject', 'course.teacher.user', 'semester'])
            ->latest()
            ->get();

        $gpa           = $grades->where('semester_id', $semester?->id)->avg('gpa');
        $cumulativeGpa = $grades->avg('gpa');

        return view('student.grades', compact('student', 'semester', 'grades', 'gpa', 'cumulativeGpa'));
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function getStudent(): Student
    {
        return Auth::user()->student ?? abort(403, 'Student profile not found.');
    }

    private function currentCourses(Student $student)
    {
        return $student->courses()->whereHas('semester', fn ($q) => $q->where('is_current', true));
    }

    private function currentSemester(Student $student): ?Semester
    {
        return Semester::where('is_current', true)
            ->whereHas('academicYear', fn ($q) => $q->where('institution_id', $student->institution_id))
            ->first();
    }
}
