<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\GradeLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Services\Messenger;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Exam terms, their date sheets and the grading scale. */
class ExamController extends Controller
{
    public function index()
    {
        $school = Auth::user()->institution;

        return view('exams.admin', [
            'exams' => Exam::where('institution_id', $school->id)->with('academicYear')->withCount('papers')->latest('id')->get(),
            'years' => AcademicYear::where('institution_id', $school->id)->orderByDesc('start_date')->get(),
            'scale' => $school->gradingScale(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'academic_year_id' => ['required', $this->existsInInstitution('academic_years')],
            'name'             => ['required', 'string', 'max:100', Rule::unique('exams')->where('academic_year_id', $request->input('academic_year_id'))],
        ]);

        $exam = Exam::create($data + ['institution_id' => Auth::user()->institution_id]);

        return redirect()->route('admin.exams.show', $exam)->with('success', 'Exam added. Now set the papers for each class.');
    }

    public function show(Request $request, Exam $exam)
    {
        $this->ensureSameInstitution($exam->institution_id);
        $grades = GradeLevel::where('institution_id', $exam->institution_id)->orderBy('order')->get();
        $grade  = $grades->firstWhere('id', (int) $request->query('grade')) ?? $grades->first();

        return view('exams.edit', [
            'exam'     => $exam->load('academicYear'),
            'grades'   => $grades,
            'grade'    => $grade,
            'subjects' => $grade ? $this->subjects($exam, $grade) : collect(),
            'papers'   => $exam->papers()->where('grade_level_id', $grade?->id)->get()->keyBy('subject_id'),
            'sections' => $exam->sections()->forStaff(Auth::user())->with('gradeLevel', 'campus')->get()->sortBy([['gradeLevel.order', 'asc'], ['name', 'asc']]),
        ]);
    }

    /** Save the papers of one grade. A subject without total marks has no paper. */
    public function updatePapers(Request $request, Exam $exam)
    {
        $this->ensureSameInstitution($exam->institution_id);
        $data = $request->validate([
            'grade_level_id'        => ['required', $this->existsInInstitution('grade_levels')],
            'papers'                => 'required|array',
            'papers.*.total_marks'  => 'nullable|numeric|min:1|max:1000',
            'papers.*.pass_marks'   => 'nullable|required_with:papers.*.total_marks|numeric|min:0|lte:papers.*.total_marks',
            'papers.*.date'         => ['nullable', 'date', 'after_or_equal:' . $exam->academicYear->start_date->toDateString(), 'before_or_equal:' . $exam->academicYear->end_date->toDateString()],
            'papers.*.starts_at'    => 'nullable|required_with:papers.*.ends_at|date_format:H:i',
            'papers.*.ends_at'      => 'nullable|required_with:papers.*.starts_at|date_format:H:i|after:papers.*.starts_at',
            'papers.*.room'         => 'nullable|string|max:50',
        ], [], [
            'papers.*.total_marks' => 'total marks', 'papers.*.pass_marks' => 'pass marks', 'papers.*.date' => 'date',
            'papers.*.starts_at' => 'start time', 'papers.*.ends_at' => 'end time', 'papers.*.room' => 'room',
        ]);

        $grade    = GradeLevel::find($data['grade_level_id']);
        $subjects = $this->subjects($exam, $grade);
        $rows     = $subjects->mapWithKeys(fn (Subject $subject) => [$subject->id => $data['papers'][$subject->id] ?? []])->filter(fn ($row) => !empty($row['total_marks']));
        $this->ensureNoClash($rows, $subjects);

        DB::transaction(function () use ($exam, $grade, $subjects, $rows) {
            foreach ($subjects as $subject) {
                $paper = $exam->papers()->where('grade_level_id', $grade->id)->where('subject_id', $subject->id)->withMax('marks', 'marks')->withCount('marks')->first();
                $row   = $rows[$subject->id] ?? null;

                if ($paper?->marks_count && (!$row || $row['total_marks'] < $paper->marks_max_marks)) {
                    throw ValidationException::withMessages(['papers' => "{$subject->name} already has marks, so it cannot be removed or given fewer total marks than a student scored."]);
                }

                $row
                    ? $exam->papers()->updateOrCreate(['grade_level_id' => $grade->id, 'subject_id' => $subject->id], $row)
                    : $paper?->delete();
            }
        });

        return redirect()->route('admin.exams.show', ['exam' => $exam, 'grade' => $grade->id])->with('success', "Papers saved for {$grade->name}.");
    }

    /** Show or hide the date sheet or the results. Families are told when something is shown. */
    public function publish(Request $request, Exam $exam, Messenger $messenger)
    {
        $this->ensureSameInstitution($exam->institution_id);
        $data   = $request->validate(['what' => 'required|in:date_sheet,results', 'show' => 'required|boolean']);
        $column = "{$data['what']}_published_at";
        $label  = $data['what'] === 'results' ? 'Results' : 'Date sheet';

        // Only the press that changes something sends the notices, so a double click sends one.
        $changed = Exam::whereKey($exam->id)->where(fn ($q) => $data['show'] ? $q->whereNull($column) : $q->whereNotNull($column))
            ->update([$column => $data['show'] ? now() : null]);

        if ($changed && $data['show']) {
            $this->tellFamilies($messenger, $exam, $label);
        }

        return back()->with('success', $label . ($data['show'] ? ' published. Students and parents can see it now.' : ' hidden from students and parents.'));
    }

    public function destroy(Exam $exam)
    {
        $this->ensureSameInstitution($exam->institution_id);

        if (ExamMark::whereIn('exam_paper_id', $exam->papers()->select('id'))->exists()) {
            return back()->withErrors(['exam' => 'This exam has marks, so it cannot be deleted.']);
        }
        $exam->delete();

        return redirect()->route('admin.exams')->with('success', 'Exam deleted.');
    }

    public function updateScale(Request $request)
    {
        $data = $request->validate([
            'scale'         => 'required|array|max:15',
            'scale.*.grade' => 'nullable|required_with:scale.*.min|string|max:5',
            'scale.*.min'   => 'nullable|required_with:scale.*.grade|numeric|min:0|max:100|distinct',
        ], [], ['scale.*.grade' => 'grade', 'scale.*.min' => 'lowest percentage']);

        $scale = collect($data['scale'])->filter(fn ($row) => isset($row['grade']))
            ->map(fn ($row) => ['grade' => $row['grade'], 'min' => (float) $row['min']])->sortByDesc('min')->values();

        if ($scale->last()['min'] ?? 1) {
            return back()->withInput()->withErrors(['scale' => 'The lowest grade must start at 0, so that every mark has a grade.']);
        }
        Auth::user()->institution->update(['grading_scale' => $scale->all()]);

        return back()->with('success', 'Grading scale saved.');
    }

    /** Subjects a grade studies in the exam's year. */
    private function subjects(Exam $exam, GradeLevel $grade): Collection
    {
        return Subject::whereIn('id', Course::whereIn('class_section_id', ClassSection::where('academic_year_id', $exam->academic_year_id)
            ->where('grade_level_id', $grade->id)->select('id'))->select('subject_id'))->orderBy('name')->get();
    }

    private function ensureNoClash(Collection $rows, Collection $subjects): void
    {
        $timed = $rows->filter(fn ($row) => !empty($row['date']) && !empty($row['starts_at']));

        foreach ($timed as $a => $first) {
            foreach ($timed as $b => $second) {
                if ($a < $b && $first['date'] === $second['date'] && $first['starts_at'] < $second['ends_at'] && $second['starts_at'] < $first['ends_at']) {
                    throw ValidationException::withMessages(['papers' => "{$subjects->find($a)->name} and {$subjects->find($b)->name} are at the same time."]);
                }
            }
        }
    }

    private function tellFamilies(Messenger $messenger, Exam $exam, string $label): void
    {
        Student::whereHas('enrollments', fn ($q) => $q->where('status', 'active')->whereIn('class_section_id', $exam->sections()->select('id')))
            ->with(['user', 'guardians.user'])
            ->chunkById(200, function ($students) use ($exam, $label, $messenger) {
                $messenger->send(Auth::user()->institution, 'exam', $students->map(fn (Student $student) => [
                    'student' => $student,
                    'users'   => $student->guardians->pluck('user')->push($student->user),
                    'title'   => "{$exam->name}: {$label}",
                    'body'    => "{$label} for {$exam->name} can now be seen in the app under Exams, for {$student->user->name}.",
                ]));
            });
    }
}
