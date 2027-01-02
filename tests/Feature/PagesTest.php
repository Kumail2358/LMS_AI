<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Attendance;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\DiaryEntry;
use App\Models\DisciplinaryRecord;
use App\Models\ExtracurricularActivity;
use App\Models\FeeType;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\SchoolTestCase;

/** Every page must open for the roles that can reach it, both empty and with data. */
class PagesTest extends SchoolTestCase
{
    public static function pages(): array
    {
        $common = ['/dashboard', '/offline', '/profile', '/communications/announcements', '/communications/inbox',
            '/communications/compose', '/communications/notifications', '/communications/calendar'];

        $pages = [
            'admin' => [...$common, '/announcements/create', '/admin/admissions', '/admin/admissions/create', '/admin/institution', '/admin/users',
                '/admin/users/create', '/admin/users/{user}/edit', '/admin/roles', '/admin/roles/{role}/edit', '/admin/campuses', '/admin/students', '/admin/students?search=Hamza', '/admin/students/{student}/edit', '/admin/students/import', '/admin/students/import/workbooks', '/admin/promotion', '/admin/promotion?from={section}', '/admin/academic-years', '/admin/grade-levels', '/admin/departments', '/admin/subjects',
                '/admin/class-sections', '/admin/class-sections/{section}/students', '/admin/courses', '/admin/fee-types',
                '/admin/fee-management', '/admin/fee-management?search=Hamza&status=overdue', '/admin/fee-management/invoice',
                '/quizzes', '/question-bank', '/question-bank/{subject}/{grade}', '/question-bank/{subject}/{grade}/new', '/question-bank/{subject}/{grade}/drafts', '/teaching-plan', '/teaching-plan/{course}', '/teaching-plan/syllabus/{subject}/{grade}', '/teaching-plan/lessons/{subject}/{grade}', '/diary', '/class-attendance', '/class-attendance/{section}', '/class-attendance/{section}/month', '/admin/staff-attendance', '/admin/staff-attendance/month', '/admin/staff-leave', '/my-leave', '/my-payslips', '/admin/certificates', '/admin/certificates/templates', '/admin/fee-management/online', '/admin/fee-management/offline', '/admin/staff-devices', '/admin/expenses', '/admin/expenses/download', '/admin/finance', '/admin/reports', '/admin/ai-usage', '/admin/payroll', '/admin/payroll/download', '/admin/payroll/salaries', '/admin/payroll/salaries/{teacher}', '/admin/exams', '/admin/messages', '/admin/timetable', '/admin/timetable/periods', '/admin/fee-checkout', '/admin/fee-checkout?search=Hamza', '/admin/fee-checkout?student={student}', '/admin/fee-management/challans', '/admin/fee-management/challans/print?campus_id={campus}&month=2026-01', '/admin/fee-management/classes', '/admin/fee-management/optional-fees', '/admin/fee-management/scholarships', '/admin/fee-management/settings', '/admin/fee-management/class-sheet', '/admin/fee-management/class-sheet/print', '/admin/fee-management/class-sheet/download', '/admin/fee-management/day-book', '/admin/fee-management/day-book?month=2026-12', '/admin/fee-management/day-book/download', '/admin/fee-management/class-summary', '/admin/fee-management/class-summary/download', '/admin/finance/year', '/admin/finance/year/download', '/admin/fee-management/defaulters', '/admin/fee-management/defaulters/download',
                '/records/{student}', '/records/{student}/print', '/fees/{student}'],
            'teacher' => [...$common, '/quizzes/new', '/my-leave', '/my-payslips', '/timetable', '/exams', '/quizzes', '/question-bank', '/question-bank/{subject}/{grade}', '/question-bank/{subject}/{grade}/new', '/question-bank/{subject}/{grade}/drafts', '/teaching-plan', '/teaching-plan/{course}', '/teaching-plan/syllabus/{subject}/{grade}', '/teaching-plan/lessons/{subject}/{grade}', '/diary', '/class-attendance', '/class-attendance/{section}', '/class-attendance/{section}/month', '/announcements/create', '/teacher/courses', '/teacher/courses/{course}/students',
                '/teacher/courses/{course}/attendance', '/teacher/courses/{course}/grades', '/teacher/courses/{course}/assignments',
                '/teacher/courses/{course}/assignments/create', '/records/{student}', '/records/{student}/print'],
            'student' => [...$common, '/quizzes', '/diary', '/timetable', '/exams', '/student/progress', '/student/assignments', '/student/assignments?filter=pending',
                '/student/attendance', '/student/grades', '/fees', '/records/{student}'],
            'parent' => [...$common, '/quizzes', '/homework', '/diary', '/timetable', '/exams', '/fees', '/fees/{student}', '/records/{student}', '/records/{student}/print'],
        ];

        $cases = [];
        foreach ($pages as $role => $urls) {
            foreach ($urls as $url) {
                $cases["{$role} {$url}"] = [$role, $url];
            }
        }

        return $cases;
    }

    #[DataProvider('pages')]
    public function test_page_opens(string $role, string $url): void
    {
        $url = strtr($url, [
            '{student}' => Student::first()->id,
            '{campus}'  => Student::first()->campus_id,
            '{course}'  => Course::first()->id,
            '{subject}' => Course::first()->subject_id,
            '{grade}'   => ClassSection::first()->grade_level_id,
            '{user}'    => $this->user('student')->id,
            '{teacher}' => $this->user('teacher')->id,
            '{role}'    => Role::where('name', 'Accountant')->value('id'),
            '{section}' => ClassSection::first()->id,
        ]);
        $this->signIn($role);

        $this->get($url)->assertOk();
        $this->fillSchool();
        $this->get($url)->assertOk();
    }

    public function test_detail_pages_open(): void
    {
        $this->fillSchool();
        $course     = Course::first();
        $assignment = Assignment::first();

        $this->signIn('teacher');
        $this->get(route('teacher.submissions', [$course, $assignment]))->assertOk()->assertSee('Hamza Ali');
        $this->get(route('teacher.assignments.edit', [$course, $assignment]))->assertOk();
        $this->get(route('communications.inbox.show', Message::first()))->assertOk();

        foreach (['admin', 'student', 'parent'] as $role) {
            $this->signIn($role);
            $this->get(route('fees.invoice', Invoice::first()))->assertOk()->assertSee('Rs. 5,000.00');
            $this->get(route('communications.announcements.show', Announcement::first()))->assertOk();
        }
    }

    public function test_public_pages_open(): void
    {
        $this->get('/')->assertRedirect('/login');

        foreach (['/login', '/forgot-password', '/apply', '/reset-password/abc?email=a@b.c', '/invitation/abc?email=a@b.c'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_dashboards_open_for_accounts_without_a_profile(): void
    {
        foreach (['teacher', 'student', 'parent'] as $role) {
            $user = User::factory()->create($this->user($role)->only('institution_id', 'role_id'));
            $this->actingAs($user)->get('/dashboard')->assertOk();
        }
    }

    private function fillSchool(): void
    {
        $admin   = $this->user('admin');
        $course  = Course::first();
        $student = Student::first();

        Attendance::create(['student_id' => $student->id, 'course_id' => $course->id, 'date' => today(), 'status' => 'late', 'recorded_by' => $admin->id]);
        Grade::create(['student_id' => $student->id, 'course_id' => $course->id, 'semester_id' => $course->semester_id, 'marks' => 82, 'gpa' => 3.3, 'letter_grade' => 'A-', 'status' => 'pass']);
        $work = ['course_id' => $course->id, 'teacher_id' => $course->teacher_id];
        $done = Assignment::create($work + ['title' => 'Fractions', 'due_date' => now()->addHours(3)]);
        Assignment::create($work + ['title' => 'Old work', 'due_date' => now()->subDay()]);
        Assignment::create($work + ['title' => 'No deadline']);
        Submission::create(['assignment_id' => $done->id, 'student_id' => $student->id, 'content' => 'Answer', 'status' => 'graded', 'marks_obtained' => 8, 'submitted_at' => now(), 'feedback' => 'Good']);
        Invoice::create(['institution_id' => $admin->institution_id, 'student_id' => $student->id, 'fee_type_id' => FeeType::first()->id, 'amount' => 5000, 'net_amount' => 5000, 'due_date' => today()->subDay()]);
        Announcement::create(['institution_id' => $admin->institution_id, 'created_by' => $admin->id, 'title' => 'Notice', 'body' => 'Text', 'published_at' => now()->subHour()]);
        Message::create(['sender_id' => $admin->id, 'receiver_id' => $this->user('teacher')->id, 'subject' => 'Hello', 'body' => 'Text']);
        DiaryEntry::create(['course_id' => $course->id, 'date' => today(), 'classwork' => 'Fractions', 'homework' => 'Page 12']);
        DisciplinaryRecord::create(['student_id' => $student->id, 'reported_by' => $admin->id, 'type' => 'warning', 'description' => 'Late', 'incident_date' => today()]);
        ExtracurricularActivity::create(['student_id' => $student->id, 'activity_name' => 'Cricket', 'category' => 'sports', 'start_date' => today()]);
        foreach (User::all() as $user) {
            Notification::create(['user_id' => $user->id, 'type' => 'info', 'title' => 'Hi', 'body' => 'Text']);
        }
    }
}
