<?php

namespace App\Services;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\DailyAttendance;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamPaper;
use App\Models\Invoice;
use App\Models\OfflineCounter;
use App\Models\Payment;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use App\Support\SavedState;
use Illuminate\Support\Collection;

/** What a device keeps so that one person can work without internet, and only what that person may see. */
class OfflinePack
{
    /** How long a device may use its copy. Late fines are worked out for each of these days. */
    public const DAYS = 8;

    public function __construct(private ClassDiary $diary, private ReceiptBook $book) {}

    public function for(User $user, ?OfflineCounter $counter): array
    {
        return [
            'user'       => ['id' => $user->id, 'name' => $user->name],
            'school'     => $user->institution->name,
            'currency'   => $user->institution->currency === 'PKR' ? 'Rs.' : $user->institution->currency,
            'timezone'   => config('app.timezone'),
            'made_at'    => now()->toIso8601String(),
            'today'      => today()->toDateString(),
            'days'       => self::DAYS,
            'pages'      => $this->pages($user),
            'sections'   => $this->sections($user),
            'courses'    => $this->courses($user),
            'papers'     => $this->papers($user),
            'may_choose_counter' => $user->can('fees.manage'),
            'counter'    => $counter ? $this->counter($counter) : null,
        ];
    }

    /** @return array<int, array{url: string, name: string}> pages to keep a copy of. None of them is for writing. */
    private function pages(User $user): array
    {
        $pages = [['dashboard', 'Dashboard']];

        if ($user->isStudent() || $user->isParent()) {
            $children = $user->isParent() ? ($user->guardian?->students()->with('user')->get() ?? collect()) : collect();
            $each     = [['timetable', 'Timetable'], ['exams', 'Exams']];
            if ($user->can('feature', 'diary')) {
                $each[] = ['diary', 'Class Diary'];
            }
            if ($user->isParent() && $user->can('feature', 'homework')) {
                $each[] = ['homework', 'Homework'];
            }
            foreach ($each as [$route, $name]) {
                $pages[] = [$route, $name];
                // A parent of several children picks one with ?student=.
                foreach ($children->count() > 1 ? $children : [] as $child) {
                    $pages[] = [$route, "{$name}: {$child->user->name}", ['student' => $child->id]];
                }
            }
            $pages[] = ['fees.index', 'Fees'];
            foreach ($children->count() > 1 ? $children : [] as $child) {
                $pages[] = ['fees.student', "Fees: {$child->user->name}", [$child->id]];
            }
            if ($user->isStudent()) {
                array_push($pages, ['student.progress', 'Academic Progress'], ['student.attendance', 'Attendance'], ['student.grades', 'Grades']);
                if ($user->can('feature', 'homework')) {
                    $pages[] = ['student.assignments', 'Assignments'];
                }
            }
        } elseif ($user->isTeacher()) {
            array_push($pages, ['timetable', 'Timetable'], ['exams', 'Exams'], ['teacher.courses', 'My Courses']);
            foreach ($this->diary->coursesOf($user) as $course) {
                $pages[] = ['teacher.course.students', "Class list: {$course->subject->name}, {$course->classSection->gradeLevel?->name} {$course->classSection->name}", [$course->id]];
            }
        } elseif ($user->can('academics.manage')) {
            $pages[] = ['admin.timetable', 'Timetable'];
        }
        array_push($pages, ['communications.announcements', 'Announcements'], ['communications.calendar', 'Calendar']);

        return array_map(fn (array $page) => ['url' => route($page[0], $page[2] ?? []), 'name' => $page[1]], $pages);
    }

    /** Class lists for the daily register, with what is marked today. */
    private function sections(User $user): array
    {
        if (!$user->can('attendance.manage') && !$user->teacher) {
            return [];
        }
        $sections = ClassSection::query()
            ->when($user->can('attendance.manage'), fn ($q) => $q->forStaff($user), fn ($q) => $q->where('class_teacher_id', $user->teacher->id))
            ->whereHas('academicYear', fn ($q) => $q->where('is_current', true))
            ->with(['gradeLevel', 'academicYear'])->get()->sortBy([['gradeLevel.order', 'asc'], ['name', 'asc']])->values();
        $members = Enrollment::whereIn('class_section_id', $sections->modelKeys())->where('status', 'active')->distinct()->get(['class_section_id', 'student_id'])->groupBy('class_section_id');
        $names   = $this->names($members->flatten()->pluck('student_id'));
        $records = DailyAttendance::whereIn('class_section_id', $sections->modelKeys())->whereDate('date', today())->get()->groupBy('class_section_id');

        return $sections->map(function (ClassSection $section) use ($members, $names, $records) {
            $state = SavedState::ofRegister($records->get($section->id, []));

            return [
                'id'       => $section->id,
                'name'     => trim("{$section->gradeLevel?->name} {$section->name}"),
                'from'     => $section->academicYear->start_date->toDateString(),
                'to'       => $section->academicYear->end_date->toDateString(),
                'students' => $names->only($members->get($section->id, collect())->pluck('student_id'))->values()->all(),
                'marked'   => (object) $state,
                'seen'     => SavedState::code($state),
            ];
        })->all();
    }

    /** A teacher's courses for the diary, with what is written today. */
    private function courses(User $user): array
    {
        $semester = Semester::currentFor($user->institution_id);
        if (!$user->isTeacher() || !$semester || $user->cannot('feature', 'diary')) {
            return [];
        }
        $courses = $this->diary->coursesOf($user);
        $entries = $this->diary->entries($courses, today());

        return $courses->map(function (Course $course) use ($entries, $semester) {
            $state = SavedState::ofDiary($entries->get($course->id));

            return [
                'id'      => $course->id,
                'name'    => "{$course->subject->name}, " . trim("{$course->classSection->gradeLevel?->name} {$course->classSection->name}"),
                'from'    => $semester->start_date->toDateString(),
                'written' => $state,
                'seen'    => SavedState::code($state),
            ];
        })->all();
    }

    /** The papers a teacher may enter marks for, until the results are published. */
    private function papers(User $user): array
    {
        if (!$user->isTeacher() || !$user->teacher) {
            return [];
        }
        $exams = Exam::where('institution_id', $user->institution_id)->whereNull('results_published_at')
            ->whereHas('academicYear', fn ($q) => $q->where('is_current', true))->with('papers.subject')->get();
        // Two courses can cover one subject in one class.
        $courses = $user->teacher->courses()->with('classSection.gradeLevel')->get()->unique(fn (Course $course) => "{$course->class_section_id}-{$course->subject_id}");
        $papers  = collect();

        foreach ($exams as $exam) {
            foreach ($courses->where('classSection.academic_year_id', $exam->academic_year_id) as $course) {
                foreach ($exam->papers->where('subject_id', $course->subject_id)->where('grade_level_id', $course->classSection->grade_level_id) as $paper) {
                    $papers->push([$exam, $paper, $course->classSection, $paper->studentIds($course->classSection)]);
                }
            }
        }
        $names = $this->names($papers->pluck(3)->flatten());
        $marks = ExamMark::whereIn('exam_paper_id', $papers->pluck('1.id'))->get()->groupBy('exam_paper_id');

        return $papers->map(function (array $row) use ($names, $marks) {
            /** @var ExamPaper $paper */
            [$exam, $paper, $section, $ids] = $row;
            $state = SavedState::ofMarks($marks->get($paper->id, collect())->whereIn('student_id', $ids));

            return [
                'id'         => $paper->id,
                'section_id' => $section->id,
                'name'       => "{$paper->subject->name}, " . trim("{$section->gradeLevel?->name} {$section->name}"),
                'exam'       => $exam->name,
                'total'      => $paper->total_marks,
                'students'   => $names->only($ids)->values()->all(),
                'entered'    => (object) $state,
                'seen'       => SavedState::code($state),
            ];
        })->values()->all();
    }

    /** @return Collection<int, array{id: int, name: string, no: string}> by student id, in order of name */
    private function names(Collection $ids): Collection
    {
        return Student::whereIn('id', $ids->unique())->with('user')->get()->sortBy('user.name')
            ->mapWithKeys(fn (Student $student) => [$student->id => ['id' => $student->id, 'name' => $student->user->name, 'no' => $student->student_id]]);
    }

    /** Every student of the campus and their unpaid vouchers. */
    private function counter(OfflineCounter $counter): array
    {
        $head = ['id' => $counter->id, 'name' => $counter->name, 'campus' => $counter->campus->name, 'stopped' => $counter->stopped_at !== null];
        if ($counter->stopped_at) {
            return $head;
        }
        $school = $counter->institution;
        $bills  = Invoice::whereHas('student', fn ($q) => $q->where('campus_id', $counter->campus_id))->unpaid()->withPaid()->with('feeType')->get()
            ->each(fn (Invoice $invoice) => $invoice->setRelation('institution', $school))->groupBy('student_id');
        $students = Student::where('campus_id', $counter->campus_id)->where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $bills->keys()))
            ->with(['user', 'gradeLevel', 'guardians.user'])->get();

        return $head + [
            'look'        => $counter->payments()->needsLook()->count(),
            'last_number' => (int) $counter->payments()->max('number'),
            'next_book'   => $this->book->next($counter->campus_id),
            'methods'     => Payment::OFFICE_METHODS,
            'students'    => $students->sortBy('user.name')->map(fn (Student $student) => [
                'id'      => $student->id,
                'name'    => $student->user->name,
                'no'      => $student->student_id,
                'class'   => $student->gradeLevel?->name,
                'parents' => $student->guardians->map(fn ($guardian) => trim("{$guardian->user?->name} {$guardian->user?->phone}"))->implode(', '),
                // Children who share one of these are one family.
                'family'  => $student->guardians->modelKeys(),
                'bills'   => Invoice::inPayingOrder($bills->get($student->id, Invoice::newModelInstance()->newCollection()))->map(fn (Invoice $invoice) => [
                    'id'    => $invoice->id,
                    'no'    => $invoice->invoice_number,
                    'title' => $invoice->title,
                    'until' => $invoice->due_date->toDateString(),
                    'due'   => $this->dueByDay($invoice),
                ])->all(),
            ])->values()->all(),
        ];
    }

    /** @return float[] one amount for each day from today, or a single one when it stays the same */
    private function dueByDay(Invoice $invoice): array
    {
        $days = array_map(fn (int $day) => $invoice->dueOn(today()->addDays($day)), range(0, self::DAYS - 1));

        return count(array_unique($days)) === 1 ? [$days[0]] : $days;
    }
}
