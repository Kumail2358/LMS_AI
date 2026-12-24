<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ValidatesQuestions;
use App\Models\Course;
use App\Models\GradeLevel;
use App\Models\Question;
use App\Models\QuestionDraft;
use App\Models\Subject;
use App\Models\SyllabusTopic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Questions of a subject in a class, shared by the office and every teacher who teaches it. */
class QuestionBankController extends Controller
{
    use ValidatesQuestions;

    public function index()
    {
        $user = Auth::user();
        abort_unless($user->can('academics.manage') || $user->isTeacher(), 403);

        // One card for each subject in each class, however many sections it has.
        $banks = Course::forStaffOrTeacher($user)->with(['subject', 'classSection.gradeLevel'])->get()
            ->filter(fn (Course $course) => $course->classSection->gradeLevel)
            ->unique(fn (Course $course) => "{$course->subject_id}.{$course->classSection->grade_level_id}")
            ->sortBy([['classSection.gradeLevel.order', 'asc'], ['subject.name', 'asc']])
            ->map(fn (Course $course) => ['subject' => $course->subject, 'gradeLevel' => $course->classSection->gradeLevel,
                'count' => Question::bank($course->subject_id, $course->classSection->grade_level_id)->count()]);

        return view('question-bank.index', compact('banks'));
    }

    public function show(Request $request, Subject $subject, GradeLevel $gradeLevel)
    {
        $this->ensureTeaches($subject, $gradeLevel);

        return view('question-bank.show', [
            'subject'    => $subject,
            'gradeLevel' => $gradeLevel,
            'topics'     => SyllabusTopic::syllabus($subject->id, $gradeLevel->id)->pluck('title', 'id'),
            'drafts'     => QuestionDraft::bank($subject->id, $gradeLevel->id)->count(),
            'questions'  => Question::bank($subject->id, $gradeLevel->id)->filtered($request)->with('topic')->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    public function create(Request $request, Subject $subject, GradeLevel $gradeLevel)
    {
        // The next question is usually about the same topic.
        return $this->form($subject, $gradeLevel, new Question($request->only('syllabus_topic_id')));
    }

    public function store(Request $request, Subject $subject, GradeLevel $gradeLevel)
    {
        $this->ensureTeaches($subject, $gradeLevel);
        $question = Question::create($this->validatedQuestion($request, $subject, $gradeLevel)
            + ['subject_id' => $subject->id, 'grade_level_id' => $gradeLevel->id, 'created_by' => Auth::id()]);

        return redirect()->route('question-bank.create', array_filter([$subject->id, $gradeLevel->id, 'syllabus_topic_id' => $question->syllabus_topic_id]))
            ->with('success', 'Question saved. You can add the next one.');
    }

    public function edit(Subject $subject, GradeLevel $gradeLevel, Question $question)
    {
        $this->ensureInBank($question, $subject, $gradeLevel);

        return $this->form($subject, $gradeLevel, $question);
    }

    public function update(Request $request, Subject $subject, GradeLevel $gradeLevel, Question $question)
    {
        $this->ensureTeaches($subject, $gradeLevel);
        $this->ensureInBank($question, $subject, $gradeLevel);
        $question->update($this->validatedQuestion($request, $subject, $gradeLevel));

        return redirect()->route('question-bank.show', [$subject, $gradeLevel])->with('success', 'Question saved. Quizzes that already use it keep the old version.');
    }

    public function destroy(Subject $subject, GradeLevel $gradeLevel, Question $question)
    {
        $this->ensureTeaches($subject, $gradeLevel);
        $this->ensureInBank($question, $subject, $gradeLevel);
        $question->delete();

        return redirect()->route('question-bank.show', [$subject, $gradeLevel])->with('success', 'Question deleted. Quizzes that already use it keep their copy.');
    }

    private function form(Subject $subject, GradeLevel $gradeLevel, Question $question)
    {
        $this->ensureTeaches($subject, $gradeLevel);

        return view('question-bank.form', [
            'subject'    => $subject,
            'gradeLevel' => $gradeLevel,
            'question'   => $question,
            'topics'     => SyllabusTopic::syllabus($subject->id, $gradeLevel->id)->pluck('title', 'id'),
        ]);
    }

    private function ensureInBank(Question $question, Subject $subject, GradeLevel $gradeLevel): void
    {
        abort_unless($question->subject_id === $subject->id && $question->grade_level_id === $gradeLevel->id, 404);
    }
}
