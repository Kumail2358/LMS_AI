<?php

namespace App\Http\Controllers;

use App\Models\ClassSection;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamPaper;
use App\Models\Student;
use App\Services\ReportCards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What teachers, students and parents do with exams: enter marks, read date sheets and report cards. */
class ExamController extends Controller
{
    public function index(Request $request, ReportCards $reports)
    {
        $user = Auth::user();

        if ($user->can('exams.manage')) {
            return redirect()->route('admin.exams');
        }

        $exams = Exam::where('institution_id', $user->institution_id)->with(['papers.subject', 'papers.gradeLevel', 'academicYear'])->latest('id');

        if ($user->isTeacher()) {
            $exams    = $exams->whereHas('academicYear', fn ($q) => $q->where('is_current', true))->get();
            $sections = ClassSection::where('class_teacher_id', $user->teacher?->id ?? 0)->with('gradeLevel')->get();
            $courses  = $user->teacher?->courses()->with(['classSection.gradeLevel', 'subject'])->get() ?? collect();

            return view('exams.teacher', compact('exams', 'sections', 'courses'));
        }

        $children = $user->isParent() ? ($user->guardian?->students()->with('user')->get() ?? collect()) : collect([$user->student])->filter();
        $student  = $children->firstWhere('id', (int) $request->query('student')) ?? $children->first();
        $exams    = $exams->where(fn ($q) => $q->whereNotNull('date_sheet_published_at')->orWhereNotNull('results_published_at'))->get()
            ->map(fn (Exam $exam) => ['exam' => $exam, 'section' => $student ? $reports->sectionOf($exam, $student) : null])
            ->filter(fn (array $row) => $row['section']);

        return view('exams.family', compact('exams', 'children', 'student'));
    }

    // ── Marks ──────────────────────────────────────────────────────────────────

    public function marks(Exam $exam, ExamPaper $paper, ClassSection $section)
    {
        $this->authorizeMarks($exam, $paper, $section);

        return view('exams.marks', [
            'exam'     => $exam,
            'paper'    => $paper->load('subject'),
            'section'  => $section->load('gradeLevel'),
            'students' => Student::whereIn('id', $paper->studentIds($section))->with('user')->get()->sortBy('user.name'),
            'marks'    => $paper->marks()->get()->keyBy('student_id'),
            'locked'   => $this->isLocked($exam),
        ]);
    }

    public function saveMarks(Request $request, Exam $exam, ExamPaper $paper, ClassSection $section)
    {
        $this->authorizeMarks($exam, $paper, $section);
        abort_if($this->isLocked($exam), 403, 'Results are published. Ask the office to correct marks.');

        $data = $request->validate([
            'marks'    => 'nullable|array',
            'marks.*'  => 'nullable|numeric|min:0|max:' . $paper->total_marks,
            'absent'   => 'nullable|array',
        ], ['marks.*' => "Marks must be from 0 to {$paper->total_marks}."]);

        DB::transaction(function () use ($paper, $section, $data) {
            $total = ExamPaper::whereKey($paper->id)->lockForUpdate()->value('total_marks');

            foreach ($paper->studentIds($section) as $id) {
                $absent = isset($data['absent'][$id]);
                $marks  = $absent ? null : ($data['marks'][$id] ?? null);
                if ($marks > $total) {
                    throw ValidationException::withMessages(['marks' => 'The total marks were just changed. Check the marks again.']);
                }

                // An empty box means not marked yet, which is not the same as absent.
                $absent || $marks !== null
                    ? $paper->marks()->updateOrCreate(['student_id' => $id], ['marks' => $marks, 'entered_by' => Auth::id()])
                    : ExamMark::where('exam_paper_id', $paper->id)->where('student_id', $id)->delete();
            }
        });

        return back()->with('success', 'Marks saved.');
    }

    // ── Report cards ───────────────────────────────────────────────────────────

    /** Every card of a class, for the office and the class teacher to check and print. */
    public function sectionCards(Exam $exam, ClassSection $section, ReportCards $reports)
    {
        $this->authorizeExamSection($exam, $section);
        $user = Auth::user();
        abort_unless($this->managesSection($section) || ($user->teacher && $section->class_teacher_id === $user->teacher->id), 403);

        return view('exams.report-cards', ['exam' => $exam, 'section' => $section, 'cards' => $reports->forSection($exam, $section)]);
    }

    public function studentCard(Exam $exam, Student $student, ReportCards $reports)
    {
        $user    = Auth::user();
        $isOwn   = $user->student?->id === $student->id || $user->guardian?->students()->whereKey($student->id)->exists();
        abort_unless($isOwn && $exam->results_published_at, 403);
        $section = $reports->sectionOf($exam, $student) ?? abort(404);

        return view('exams.report-cards', ['exam' => $exam, 'section' => $section, 'cards' => $reports->forSection($exam, $section)->only($student->id)]);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function authorizeMarks(Exam $exam, ExamPaper $paper, ClassSection $section): void
    {
        $this->authorizeExamSection($exam, $section);
        abort_unless($paper->exam_id === $exam->id && $paper->grade_level_id === $section->grade_level_id, 404);

        $teacher = Auth::user()->teacher;
        abort_unless($this->managesSection($section) || ($teacher && $paper->courses($section)->where('teacher_id', $teacher->id)->exists()), 403);
    }

    private function authorizeExamSection(Exam $exam, ClassSection $section): void
    {
        $this->ensureSameInstitution($exam->institution_id);
        abort_unless($section->academic_year_id === $exam->academic_year_id, 404);
    }

    private function managesSection(ClassSection $section): bool
    {
        return Auth::user()->can('exams.manage') && $section->isInScopeOf(Auth::user());
    }

    /** Once families can see results, only the office may change them. */
    private function isLocked(Exam $exam): bool
    {
        return $exam->results_published_at && Auth::user()->cannot('exams.manage');
    }
}
