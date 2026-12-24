<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\Student;
use App\Models\SyllabusTopic;
use App\Services\Messenger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Setting quizzes: teachers for their own courses, while the office only reads. */
class QuizController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        if ($user->can('academics.manage') || $user->isTeacher()) {
            return view('quizzes.staff-index', [
                'canCreate' => $user->isTeacher(),
                'quizzes'   => Quiz::whereIn('course_id', Course::forStaffOrTeacher($user)->select('courses.id'))
                    ->with(['course.subject', 'course.classSection.gradeLevel', 'course.teacher.user'])
                    ->withCount(['questions', 'attempts'])->latest('opens_at')->paginate(30),
            ]);
        }
        abort_unless($user->isStudent() || $user->isParent(), 403);
        [$children, $student] = $this->chosenStudent($request);

        $quizzes = Quiz::whereNotNull('published_at')
            ->whereIn('course_id', $student ? $student->courses()->wherePivot('status', 'active')->pluck('courses.id') : [])
            ->whereHas('course.semester', fn ($q) => $q->where('is_current', true))
            ->with(['course.subject', 'questions', 'attempts' => fn ($q) => $q->where('student_id', $student?->id)])
            ->orderByDesc('closes_at')->get();
        $quizzes->each(fn (Quiz $quiz) => $quiz->attempts->filter(fn ($attempt) => !$attempt->submitted_at && !$attempt->takesAnswers())->each->finish());

        return view('quizzes.student-index', compact('children', 'student', 'quizzes'));
    }

    public function create()
    {
        return view('quizzes.form', [
            'quiz'    => new Quiz(),
            'courses' => $this->ownCourses()->with(['subject', 'classSection.gradeLevel'])->get()
                ->mapWithKeys(fn (Course $course) => [$course->id => "{$course->subject->name}, {$course->classSection->gradeLevel?->name} {$course->classSection->name}"]),
        ]);
    }

    public function store(Request $request)
    {
        $course = ['course_id' => ['required', Rule::in($this->ownCourses()->pluck('id'))]];
        $quiz   = Quiz::create($this->validated($request, $course));

        return redirect()->route('quizzes.show', $quiz)->with('success', 'Quiz created. Now add its questions.');
    }

    public function show(Request $request, Quiz $quiz)
    {
        $this->ensureCanSee($quiz);
        $quiz->finishExpired();
        $quiz->load(['course.subject', 'course.classSection.gradeLevel', 'course.teacher.user', 'questions', 'attempts.student.user']);
        $canChange = $this->owns($quiz) && $quiz->attempts->isEmpty();
        $section   = $quiz->course->classSection;

        return view('quizzes.show', [
            'quiz'      => $quiz,
            'owns'      => $this->owns($quiz),
            'canChange' => $canChange,
            'attempts'  => $quiz->attempts->keyBy('student_id'),
            'students'  => $this->students($quiz)->merge($quiz->attempts->pluck('student'))->unique('id')->sortBy('user.name'),
            'topics'    => $canChange ? SyllabusTopic::syllabus($quiz->course->subject_id, $section->grade_level_id)->pluck('title', 'id') : collect(),
            'bank'      => $canChange
                ? Question::bank($quiz->course->subject_id, $section->grade_level_id)->whereNotIn('id', $quiz->questions->pluck('question_id')->filter())
                    ->filtered($request)->with('topic')->latest('id')->limit(100)->get()
                : collect(),
        ]);
    }

    public function edit(Quiz $quiz)
    {
        abort_unless($this->owns($quiz), 403);

        return view('quizzes.form', ['quiz' => $quiz, 'courses' => null]);
    }

    public function update(Request $request, Quiz $quiz)
    {
        abort_unless($this->owns($quiz), 403);
        $quiz->update($this->validated($request));

        return redirect()->route('quizzes.show', $quiz)->with('success', 'Quiz saved.');
    }

    public function destroy(Quiz $quiz)
    {
        abort_unless($this->owns($quiz), 403);
        if (!$quiz->changeQuestions(fn () => $quiz->delete())) {
            return back()->withErrors(['quiz' => 'Students have taken this quiz, so it cannot be deleted.']);
        }

        return redirect()->route('quizzes')->with('success', 'Quiz deleted.');
    }

    /** Copy questions from the bank into the quiz. */
    public function addQuestions(Request $request, Quiz $quiz)
    {
        abort_unless($this->owns($quiz), 403);
        $data = $request->validate(['questions' => 'required|array', 'questions.*' => 'integer'], ['questions.required' => 'Tick the questions to add.']);

        $full  = false;
        $saved = $quiz->changeQuestions(function () use ($quiz, $data, &$full) {
            $present = $quiz->questions()->get(['question_id', 'position']);
            $new     = Question::bank($quiz->course->subject_id, $quiz->course->classSection->grade_level_id)
                ->whereIn('id', $data['questions'])->whereNotIn('id', $present->pluck('question_id')->filter())->orderBy('id')->get();
            if ($full = $present->count() + $new->count() > Quiz::MAX_QUESTIONS) {
                return;
            }
            foreach ($new as $index => $question) {
                QuizQuestion::create($question->only('type', 'text', 'options', 'answers', 'explanation', 'marks')
                    + ['quiz_id' => $quiz->id, 'question_id' => $question->id, 'position' => $present->max('position') + $index + 1]);
            }
        });

        return $full ? back()->withErrors(['quiz' => 'A quiz holds at most ' . Quiz::MAX_QUESTIONS . ' questions.']) : $this->afterChange($saved, 'Questions added.');
    }

    /** Change marks and order, and take questions out. */
    public function updateQuestions(Request $request, Quiz $quiz)
    {
        abort_unless($this->owns($quiz), 403);
        $data = $request->validate([
            'questions'            => 'required|array',
            'questions.*.position' => 'required|integer|between:0,9999',
            'questions.*.marks'    => 'required|numeric|min:0.5|max:100',
            'questions.*.remove'   => 'nullable|boolean',
        ], [], ['questions.*.position' => 'order', 'questions.*.marks' => 'marks']);
        $rows = $data['questions'];

        if ($quiz->published_at && $quiz->questions()->whereNotIn('id', array_keys(array_filter($rows, fn (array $row) => !empty($row['remove']))))->doesntExist()) {
            return back()->withErrors(['quiz' => 'A published quiz needs at least one question.']);
        }

        return $this->afterChange($quiz->changeQuestions(function () use ($quiz, $rows) {
            [$removed, $kept] = $quiz->questions()->whereIn('id', array_keys($rows))->get()->partition(fn (QuizQuestion $question) => !empty($rows[$question->id]['remove']));
            $removed->each->delete();
            $kept->sortBy(fn (QuizQuestion $question) => [(int) $rows[$question->id]['position'], $question->id])->values()
                ->each(fn (QuizQuestion $question, int $index) => $question->update(['position' => $index + 1, 'marks' => $rows[$question->id]['marks']]));
        }), 'Questions saved.');
    }

    public function publish(Quiz $quiz, Messenger $messenger)
    {
        abort_unless($this->owns($quiz), 403);
        if ($quiz->questions()->doesntExist()) {
            return back()->withErrors(['quiz' => 'Add at least one question first.']);
        }
        if ($quiz->hasClosed()) {
            return back()->withErrors(['quiz' => 'The closing time has passed. Change it first.']);
        }

        DB::transaction(function () use ($quiz, $messenger) {
            // In one step, so pressing Publish twice tells families once.
            if (!Quiz::whereKey($quiz->id)->whereNull('published_at')->update(['published_at' => now()])) {
                return;
            }
            $messenger->send($quiz->course->classSection->institution, 'quiz', $this->students($quiz)->load('guardians.user')->map(fn (Student $student) => [
                'student' => $student,
                'users'   => $student->guardians->pluck('user')->push($student->user),
                'title'   => 'New quiz',
                'body'    => "{$student->user->name} has a {$quiz->course->name} quiz: {$quiz->title}. It opens {$quiz->opens_at->format('D d M, g:i A')} and closes {$quiz->closes_at->format('D d M, g:i A')}.",
            ]), []);
        });

        return back()->with('success', 'Quiz published. Students and parents were told in the app.');
    }

    private function validated(Request $request, array $more = []): array
    {
        return $request->validate($more + [
            'title'        => 'required|string|max:150',
            'instructions' => 'nullable|string|max:5000',
            'opens_at'     => 'required|date',
            'closes_at'    => 'required|date|after:opens_at',
            'minutes'      => 'nullable|integer|between:1,600',
            'shuffle'      => 'boolean',
        ]) + ['shuffle' => false];
    }

    private function afterChange(bool $saved, string $text)
    {
        return $saved ? back()->with('success', $text) : back()->withErrors(['quiz' => 'A student has started this quiz, so its questions cannot change.']);
    }

    private function ownCourses()
    {
        abort_unless(Auth::user()->isTeacher(), 403);

        return Course::where('teacher_id', Auth::user()->teacher?->id ?? 0)->whereHas('semester', fn ($q) => $q->where('is_current', true));
    }

    /** Students in the course now. */
    private function students(Quiz $quiz)
    {
        return $quiz->course->students()->wherePivot('status', 'active')->with('user')->get();
    }

    private function owns(Quiz $quiz): bool
    {
        return $this->teachesCourse($quiz->course);
    }

    private function ensureCanSee(Quiz $quiz): void
    {
        abort_unless($this->canReadCourse($quiz->course), 403);
    }
}
