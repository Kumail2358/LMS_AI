<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\Grade;
use App\Models\Student;
use App\Models\Submission;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TeacherController extends Controller
{
    /** Teacher's class/course list */
    public function courses()
    {
        $teacher = $this->getTeacher();
        $courses = $teacher->courses()
            ->with(['subject','classSection.gradeLevel','semester'])
            ->whereHas('semester', fn($q) => $q->where('is_current', true))
            ->withCount('enrollments')
            ->get();

        return view('teacher.courses', compact('teacher', 'courses'));
    }

    /** Student roster for a course */
    public function courseStudents(Course $course)
    {
        $this->authorizeTeacher($course);

        $students = $course->students()
            ->with(['user','grades' => fn($q) => $q->where('course_id', $course->id)])
            ->get();

        $attendanceSummary = Attendance::where('course_id', $course->id)
            ->selectRaw('student_id, count(*) total, sum(case when status="present" then 1 else 0 end) present')
            ->groupBy('student_id')
            ->pluck(\DB::raw('round(present/total*100)'), 'student_id');

        return view('teacher.course-students', compact('course', 'students', 'attendanceSummary'));
    }

    // ── Attendance ─────────────────────────────────────────────────────────────

    public function attendanceForm(Course $course, Request $request)
    {
        $this->authorizeTeacher($course);
        $date     = $request->date('date', today()->toDateString());
        $students = $course->students()->with('user')->get();

        $existing = Attendance::where('course_id', $course->id)
            ->whereDate('date', $date)
            ->pluck('status', 'student_id');

        return view('teacher.attendance', compact('course', 'students', 'date', 'existing'));
    }

    public function saveAttendance(Request $request, Course $course)
    {
        $this->authorizeTeacher($course);

        $request->validate([
            'date'        => 'required|date',
            'attendance'  => 'required|array',
            'attendance.*'=> 'in:present,absent,late,excused',
        ]);

        $date = $request->date;

        foreach ($request->attendance as $studentId => $status) {
            Attendance::updateOrCreate(
                ['course_id' => $course->id, 'student_id' => $studentId, 'date' => $date],
                ['status' => $status, 'recorded_by' => Auth::id()]
            );
        }

        return back()->with('success', "Attendance saved for {$date}.");
    }

    // ── Grades ─────────────────────────────────────────────────────────────────

    public function gradesForm(Course $course)
    {
        $this->authorizeTeacher($course);
        $students = $course->students()->with('user')->get();

        $grades = Grade::where('course_id', $course->id)
            ->where('semester_id', $course->semester_id)
            ->pluck('marks', 'student_id');

        return view('teacher.grades', compact('course', 'students', 'grades'));
    }

    public function saveGrades(Request $request, Course $course)
    {
        $this->authorizeTeacher($course);

        $request->validate([
            'grades'   => 'required|array',
            'grades.*' => 'nullable|numeric|min:0|max:100',
        ]);

        foreach ($request->grades as $studentId => $marks) {
            if ($marks === null) continue;

            $percentage  = $marks; // assuming out of 100
            $letterGrade = Grade::computeLetterGrade($percentage);
            $gpa         = $this->markToGpa($percentage);

            Grade::updateOrCreate(
                ['student_id' => $studentId, 'course_id' => $course->id, 'semester_id' => $course->semester_id],
                ['marks' => $marks, 'letter_grade' => $letterGrade, 'gpa' => $gpa, 'status' => $marks >= 50 ? 'pass' : 'fail']
            );
        }

        return back()->with('success', 'Grades saved successfully.');
    }

    // ── Assignments ────────────────────────────────────────────────────────────

    public function assignments(Course $course)
    {
        $this->authorizeTeacher($course);
        $assignments = $course->assignments()->withCount('submissions')->latest()->get();
        return view('teacher.assignments', compact('course', 'assignments'));
    }

    public function createAssignment(Course $course)
    {
        $this->authorizeTeacher($course);
        return view('teacher.assignment-form', compact('course'));
    }

    public function storeAssignment(Request $request, Course $course)
    {
        $this->authorizeTeacher($course);

        $data = $request->validate([
            'title'                => 'required|string|max:255',
            'description'          => 'nullable|string',
            'type'                 => 'required|in:assignment,quiz,exam,project,lab_report',
            'max_marks'            => 'required|numeric|min:1',
            'passing_marks'        => 'required|numeric|min:0',
            'due_date'             => 'required|date|after:now',
            'allow_late_submission'=> 'boolean',
            'attachment'           => 'nullable|file|max:10240',
        ]);

        $data['teacher_id'] = $this->getTeacher()->id;
        $data['course_id']  = $course->id;

        if ($request->hasFile('attachment')) {
            $data['attachment'] = $request->file('attachment')->store("assignments/{$course->id}", 'public');
        }

        Assignment::create($data);

        return redirect()->route('teacher.assignments', $course)->with('success', 'Assignment created.');
    }

    public function editAssignment(Course $course, Assignment $assignment)
    {
        $this->authorizeTeacher($course);
        return view('teacher.assignment-form', compact('course', 'assignment'));
    }

    public function updateAssignment(Request $request, Course $course, Assignment $assignment)
    {
        $this->authorizeTeacher($course);

        $data = $request->validate([
            'title'                => 'required|string|max:255',
            'description'          => 'nullable|string',
            'type'                 => 'required|in:assignment,quiz,exam,project,lab_report',
            'max_marks'            => 'required|numeric|min:1',
            'passing_marks'        => 'required|numeric|min:0',
            'due_date'             => 'required|date',
            'allow_late_submission'=> 'boolean',
        ]);

        $assignment->update($data);
        return redirect()->route('teacher.assignments', $course)->with('success', 'Assignment updated.');
    }

    public function deleteAssignment(Course $course, Assignment $assignment)
    {
        $this->authorizeTeacher($course);
        $assignment->delete();
        return redirect()->route('teacher.assignments', $course)->with('success', 'Assignment deleted.');
    }

    /** View submissions for an assignment */
    public function submissions(Course $course, Assignment $assignment)
    {
        $this->authorizeTeacher($course);

        $submissions = $assignment->submissions()
            ->with('student.user')
            ->get();

        $unenrolledCount = $course->enrollments()->count() - $submissions->count();

        return view('teacher.submissions', compact('course', 'assignment', 'submissions', 'unenrolledCount'));
    }

    /** Grade a single submission */
    public function gradeSubmission(Request $request, Course $course, Assignment $assignment, Submission $submission)
    {
        $this->authorizeTeacher($course);

        $data = $request->validate([
            'marks_obtained' => "required|numeric|min:0|max:{$assignment->max_marks}",
            'feedback'       => 'nullable|string|max:2000',
        ]);

        $submission->update(array_merge($data, ['status' => 'graded', 'graded_at' => now()]));

        return back()->with('success', 'Submission graded.');
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function getTeacher(): Teacher
    {
        return Auth::user()->teacher ?? abort(403, 'Teacher profile not found.');
    }

    private function authorizeTeacher(Course $course): void
    {
        if ($course->teacher_id !== $this->getTeacher()->id) {
            abort(403, 'You are not assigned to this course.');
        }
    }

    private function markToGpa(float $marks): float
    {
        return match(true) {
            $marks >= 90 => 4.0,
            $marks >= 85 => 3.7,
            $marks >= 80 => 3.3,
            $marks >= 75 => 3.0,
            $marks >= 70 => 2.7,
            $marks >= 65 => 2.3,
            $marks >= 60 => 2.0,
            $marks >= 55 => 1.7,
            $marks >= 50 => 1.3,
            default      => 0.0,
        };
    }
}
