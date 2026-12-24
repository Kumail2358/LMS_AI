<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Attendance;
use App\Models\DailyAttendance;
use App\Models\Course;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        if ($user->isOfficeStaff()) {
            return $this->officeDashboard($user);
        }

        return match ($user->role?->slug) {
            'teacher' => $this->teacherDashboard($user),
            'student' => $this->studentDashboard($user),
            'parent'  => $this->parentDashboard($user),
            default   => abort(403, 'Your account has no role. Ask your school admin to set one.'),
        };
    }

    // ── Office Dashboard ───────────────────────────────────────────────────────

    private function officeDashboard($user)
    {
        $institution = $user->institution;

        $stats = [
            'total_students'  => Student::forStaff($user)->count(),
            'total_teachers'  => Teacher::where('institution_id', $institution->id)->workingAt($user->campus_id)->count(),
            'total_courses'   => Course::whereHas('classSection', fn($q) => $q->forStaff($user))->count(),
            'pending_invoices'=> Invoice::forStaff($user)->unpaid()->count(),
            'overdue_invoices'=> Invoice::forStaff($user)->overdue()->count(),
            'revenue_this_month' => Payment::where('status', 'success')
                ->whereHas('invoice', fn($q) => $q->forStaff($user))
                ->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->sum('amount'),
        ];

        $recentAnnouncements = Announcement::where('institution_id', $institution->id)
            ->forAudience($user->role->slug)
            ->latest()
            ->take(5)
            ->get();

        return view('dashboard.admin', compact('stats', 'recentAnnouncements', 'institution'));
    }

    // ── Teacher Dashboard ──────────────────────────────────────────────────────

    private function teacherDashboard($user)
    {
        $teacher = $user->teacher;

        if (!$teacher) {
            return view('dashboard.teacher', [
                'teacher' => null, 'courses' => collect(), 'pendingSubmissions' => 0, 'todayAttendanceTaken' => false,
                'upcomingAssignments' => collect(), 'recentAnnouncements' => collect(),
            ]);
        }

        $courses = $teacher->courses()
            ->with(['subject','classSection','semester'])
            ->withCount(['students as enrollments_count'])
            ->whereHas('semester', fn($q) => $q->where('is_current', true))
            ->get();

        $pendingSubmissions = \App\Models\Submission::whereHas('assignment', fn($q) => $q->where('teacher_id', $teacher->id))
            ->where('status', 'submitted')
            ->count();

        // A class teacher is asked for the class register, other teachers for their subjects.
        $ownSections = $teacher->classSections()->whereHas('academicYear', fn($q) => $q->where('is_current', true))->pluck('id');

        $todayAttendanceTaken = $ownSections->isNotEmpty()
            ? DailyAttendance::whereIn('class_section_id', $ownSections)->whereDate('date', today())->distinct()->count('class_section_id') === $ownSections->count()
            : Attendance::whereHas('course', fn($q) => $q->where('teacher_id', $teacher->id))->whereDate('date', today())->exists();

        $upcomingAssignments = Assignment::where('teacher_id', $teacher->id)
            ->where('due_date', '>=', now())
            ->orderBy('due_date')
            ->take(5)
            ->get();

        $recentAnnouncements = Announcement::where('institution_id', $user->institution_id)
            ->published()
            ->forAudience('teacher')
            ->latest('published_at')
            ->take(3)
            ->get();

        return view('dashboard.teacher', compact(
            'teacher', 'courses', 'pendingSubmissions',
            'todayAttendanceTaken', 'upcomingAssignments', 'recentAnnouncements'
        ));
    }

    // ── Student Dashboard ──────────────────────────────────────────────────────

    private function studentDashboard($user)
    {
        $student = $user->student;

        if (!$student) {
            return view('dashboard.student', [
                'student' => null, 'courses' => collect(), 'upcomingDeadlines' => collect(),
                'pendingInvoices' => collect(), 'semesterProgress' => 0, 'recentAnnouncements' => collect(),
            ]);
        }

        $courses = $student->courses()
            ->with(['subject','teacher.user','semester'])
            ->whereHas('semester', fn($q) => $q->where('is_current', true))
            ->get();

        $upcomingDeadlines = Assignment::whereIn('course_id', $courses->pluck('id'))
            ->where('due_date', '>=', now())
            ->orderBy('due_date')
            ->take(5)
            ->get();

        $pendingInvoices = $student->invoices()
            ->unpaid()
            ->with('feeType')
            ->get();

        $semesterProgress = $this->computeSemesterProgress($student, $courses);

        $recentAnnouncements = Announcement::where('institution_id', $user->institution_id)
            ->published()
            ->forAudience('student')
            ->latest('published_at')
            ->take(3)
            ->get();

        return view('dashboard.student', compact(
            'student', 'courses', 'upcomingDeadlines',
            'pendingInvoices', 'semesterProgress', 'recentAnnouncements'
        ));
    }

    // ── Parent Dashboard ───────────────────────────────────────────────────────

    private function parentDashboard($user)
    {
        $guardian = $user->guardian;

        if (!$guardian) {
            return view('dashboard.parent', ['guardian' => null, 'childrenData' => collect(), 'announcements' => collect()]);
        }

        $children = $guardian->students()->with(['gradeLevel', 'user'])->get();

        $childrenData = $children->map(function (Student $child) {
            return [
                'student'          => $child,
                'pending_invoices' => $child->invoices()->unpaid()->get()->sum(fn($i) => $i->amountDue()),
                'current_courses'  => $child->courses()->count(),
            ];
        });

        $announcements = Announcement::where('institution_id', $user->institution_id)
            ->published()
            ->forAudience('parent')
            ->latest('published_at')
            ->take(3)
            ->get();

        return view('dashboard.parent', compact('guardian', 'childrenData', 'announcements'));
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function computeSemesterProgress(Student $student, $courses): float
    {
        if ($courses->isEmpty()) return 0;

        $totalCourses   = $courses->count();
        $completedUnits = 0;

        foreach ($courses as $course) {
            $assignmentIds    = $course->assignments()->where('online_submission', true)->pluck('id');
            $totalAssignments = $assignmentIds->count();
            if ($totalAssignments === 0) continue;

            $submitted = \App\Models\Submission::where('student_id', $student->id)
                ->whereIn('assignment_id', $assignmentIds)
                ->whereIn('status', ['submitted','graded'])
                ->count();

            $completedUnits += ($submitted / $totalAssignments);
        }

        return round(($completedUnits / $totalCourses) * 100, 1);
    }
}
