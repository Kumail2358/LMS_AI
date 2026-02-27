<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\Grade;
use App\Models\Student;
use App\Models\Submission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class StudentController extends Controller
{
    // ── Academic Progress ──────────────────────────────────────────────────────

    public function academicProgress()
    {
        $student = $this->getStudent();

        $currentCourses = $student->courses()
            ->with(['subject','teacher.user','semester','assignments'])
            ->whereHas('semester', fn($q) => $q->where('is_current', true))
            ->get();

        // Per-course progress
        $courseProgress = $currentCourses->map(function (Course $course) use ($student) {
            $totalAssignments = $course->assignments->count();
            $submitted = Submission::where('student_id', $student->id)
                ->whereIn('assignment_id', $course->assignments->pluck('id'))
                ->whereIn('status',['submitted','graded'])
                ->count();

            $grade = Grade::where('student_id', $student->id)
                ->where('course_id', $course->id)
                ->first();

            $attendanceRate = $this->getAttendanceRate($student->id, $course->id);

            return [
                'course'          => $course,
                'progress'        => $totalAssignments > 0 ? round($submitted / $totalAssignments * 100) : 0,
                'grade'           => $grade,
                'attendance_rate' => $attendanceRate,
            ];
        });

        // Overall semester progress
        $overallProgress = $courseProgress->avg('progress');

        // Upcoming deadlines
        $deadlines = Assignment::whereIn('course_id', $currentCourses->pluck('id'))
            ->where('due_date', '>=', now())
            ->orderBy('due_date')
            ->with('course.subject')
            ->get()
            ->map(function (Assignment $a) use ($student) {
                $submission = $a->submissionByStudent($student->id);
                return [
                    'assignment' => $a,
                    'submitted'  => $submission && in_array($submission->status, ['submitted','graded']),
                    'urgent'     => $a->due_date->diffInHours(now()) <= 24,
                ];
            });

        return view('student.academic-progress', compact('student','courseProgress','overallProgress','deadlines'));
    }

    // ── Assignments & Submissions ──────────────────────────────────────────────

    public function assignments()
    {
        $student = $this->getStudent();

        $assignments = Assignment::whereIn('course_id', $student->courses()->pluck('courses.id'))
            ->with('course.subject','submissions' => fn($q) => $q->where('student_id', $student->id))
            ->orderBy('due_date')
            ->get();

        return view('student.assignments', compact('student','assignments'));
    }

    public function submitAssignment(Request $request, Assignment $assignment)
    {
        $student = $this->getStudent();

        $request->validate([
            'content'    => 'nullable|string',
            'attachment' => 'nullable|file|max:10240',
        ]);

        $isLate = $assignment->due_date && now()->greaterThan($assignment->due_date);

        if ($isLate && !$assignment->allow_late_submission) {
            return back()->withErrors(['assignment' => 'Late submissions are not allowed for this assignment.']);
        }

        $data = [
            'assignment_id' => $assignment->id,
            'student_id'    => $student->id,
            'content'       => $request->content,
            'submitted_at'  => now(),
            'is_late'       => $isLate,
            'status'        => 'submitted',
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

        $courses = $student->courses()
            ->with('subject')
            ->whereHas('semester', fn($q) => $q->where('is_current', true))
            ->get();

        $summary = $courses->map(function (Course $course) use ($student) {
            $records = Attendance::where('student_id', $student->id)
                ->where('course_id', $course->id)
                ->get();

            $total   = $records->count();
            $present = $records->whereIn('status',['present','late'])->count();

            return [
                'course'   => $course,
                'total'    => $total,
                'present'  => $present,
                'absent'   => $records->where('status','absent')->count(),
                'rate'     => $total > 0 ? round($present / $total * 100) : 0,
                'records'  => $records,
            ];
        });

        return view('student.attendance', compact('student','summary'));
    }

    // ── Grades ─────────────────────────────────────────────────────────────────

    public function grades()
    {
        $student = $this->getStudent();

        $grades = Grade::where('student_id', $student->id)
            ->with(['course.subject','semester'])
            ->orderByDesc('created_at')
            ->get();

        $currentSemesterGpa = $grades
            ->where('semester.is_current', true)
            ->avg('gpa');

        $cumulativeGpa = $grades->avg('gpa');

        return view('student.grades', compact('student','grades','currentSemesterGpa','cumulativeGpa'));
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function getStudent(): Student
    {
        return Auth::user()->student ?? abort(403, 'Student profile not found.');
    }

    private function getAttendanceRate(int $studentId, int $courseId): int
    {
        $total   = Attendance::where('student_id', $studentId)->where('course_id', $courseId)->count();
        $present = Attendance::where('student_id', $studentId)->where('course_id', $courseId)
            ->whereIn('status',['present','late'])->count();

        return $total > 0 ? round($present / $total * 100) : 0;
    }
}
