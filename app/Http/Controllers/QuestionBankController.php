<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\GradeLevel;
use App\Models\Question;
use App\Models\Subject;
use App\Models\SyllabusTopic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Questions of a subject in a class, shared by the office and every teacher who teaches it. */
class QuestionBankController extends Controller
{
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
        $question = Question::create($this->validated($request, $subject, $gradeLevel)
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
        $question->update($this->validated($request, $subject, $gradeLevel));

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

    private function validated(Request $request, Subject $subject, GradeLevel $gradeLevel): array
    {
        $data = $request->validate([
            'type'              => ['required', Rule::in(array_keys(Question::TYPES))],
            'text'              => 'required|string|max:5000',
            'difficulty'        => ['required', Rule::in(array_keys(Question::DIFFICULTIES))],
            'syllabus_topic_id' => ['nullable', Rule::exists('syllabus_topics', 'id')->where('subject_id', $subject->id)->where('grade_level_id', $gradeLevel->id)],
            'marks'             => 'required|numeric|min:0.5|max:100',
            'explanation'       => 'nullable|string|max:5000',
            'options'           => ['nullable', 'array', 'max:' . Question::MAX_OPTIONS],
            'options.*'         => 'nullable|string|max:500',
            'right'             => 'nullable|array',
            'right.*'           => 'integer',
            'accepted'          => 'nullable|string|max:2000',
        ]);
        $fail = fn (string $field, string $text) => throw ValidationException::withMessages([$field => $text]);

        if ($data['type'] === 'typed') {
            $answers = collect(preg_split('/\R/u', $data['accepted'] ?? ''))->map(fn (string $line) => trim($line))->filter(fn (string $line) => $line !== '')->unique()->values()->all();
            $options = null;
            $answers ?: $fail('accepted', 'Write at least one answer to accept.');
        } else {
            // Empty rows are dropped, so the right answers get the numbers of what is left.
            $rows    = collect($data['options'] ?? [])->filter(fn (?string $option) => filled($option));
            $right   = array_map('intval', $data['right'] ?? []);
            $options = $rows->values()->all();
            $answers = $rows->keys()->filter(fn (int $number) => in_array($number, $right, true))->keys()->all();

            count($options) >= 2 || $fail('options', 'Write at least two options.');
            count(array_unique($options)) === count($options) || $fail('options', 'Two options are the same.');
            count(array_unique($right)) === count($answers) || $fail('right', 'An empty option is ticked as right.');
            $answers ?: $fail('right', 'Tick the right option.');
            $data['type'] !== 'one' || count($answers) === 1 || $fail('right', 'Tick only one right option, or choose "Several right answers".');
        }

        return ['options' => $options, 'answers' => $answers] + collect($data)->except(['right', 'accepted'])->all() + ['syllabus_topic_id' => null, 'explanation' => null];
    }

    private function ensureInBank(Question $question, Subject $subject, GradeLevel $gradeLevel): void
    {
        abort_unless($question->subject_id === $subject->id && $question->grade_level_id === $gradeLevel->id, 404);
    }
}
