<?php

namespace App\Http\Controllers;

use App\Ai\AiUnavailable;
use App\Ai\Assistant;
use App\Models\GradeLevel;
use App\Models\LessonPlan;
use App\Models\Subject;
use App\Models\SyllabusTopic;
use App\Services\LessonWriter;
use App\Services\QuestionWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Lesson plans of a subject in a class, shared by the office and every teacher who teaches it. */
class LessonPlanController extends Controller
{
    public function index(Subject $subject, GradeLevel $gradeLevel, Assistant $assistant)
    {
        $this->ensureTeaches($subject, $gradeLevel);

        return view('lesson-plans.index', [
            'subject'    => $subject,
            'gradeLevel' => $gradeLevel,
            'assistant'  => $assistant,
            'topics'     => $this->topics($subject, $gradeLevel),
            'lessons'    => $this->lessons($subject, $gradeLevel)->with('author', 'topic')->latest('id')->paginate(25),
        ]);
    }

    public function store(Request $request, Subject $subject, GradeLevel $gradeLevel, LessonWriter $writer)
    {
        $this->ensureTeaches($subject, $gradeLevel);
        $data = $request->validate([
            'syllabus_topic_id' => ['nullable', 'required_without:topic', Rule::in($this->topics($subject, $gradeLevel)->keys())],
            'topic'             => 'nullable|string|max:255',
            'minutes'           => 'required|integer|min:10|max:180',
            'slides'            => 'required|integer|min:0|max:' . LessonWriter::MAX_SLIDES,
            'language'          => ['required', Rule::in(array_keys(QuestionWriter::LANGUAGES))],
            'notes'             => 'nullable|string|max:3000',
        ], ['syllabus_topic_id.required_without' => 'Choose a topic, or write your own.']);
        $topic = SyllabusTopic::find($data['syllabus_topic_id'] ?? null);
        set_time_limit(120);

        try {
            $lesson = $writer->write(Auth::user(), $subject, $gradeLevel, $topic, [
                'topic' => $data['topic'] ?? $topic->title, 'minutes' => (int) $data['minutes'], 'slides' => (int) $data['slides'], 'language' => $data['language'], 'notes' => $data['notes'] ?? null]);
        } catch (AiUnavailable $problem) {
            return redirect()->route('lesson-plans', [$subject, $gradeLevel])->withInput()->with('error', $problem->getMessage());
        }

        return redirect()->route('lesson-plans.edit', [$subject, $gradeLevel, $lesson])->with('success', 'The lesson is written. Read it, change what you want, and save it.');
    }

    public function edit(Subject $subject, GradeLevel $gradeLevel, int $lesson)
    {
        return view('lesson-plans.edit', ['subject' => $subject, 'gradeLevel' => $gradeLevel, 'lesson' => $this->find($subject, $gradeLevel, $lesson)]);
    }

    /** Saving says that a teacher has read it. */
    public function update(Request $request, Subject $subject, GradeLevel $gradeLevel, int $lesson)
    {
        $lesson = $this->find($subject, $gradeLevel, $lesson);
        $data   = $request->validate([
            'title'            => 'required|string|max:255',
            'minutes'          => 'required|integer|min:10|max:180',
            'goals'            => 'nullable|string|max:5000',
            'materials'        => 'nullable|string|max:5000',
            'homework'         => 'nullable|string|max:5000',
            'steps'            => 'nullable|array|max:' . LessonPlan::MAX_STEPS,
            'steps.*.title'    => 'nullable|string|max:255',
            'steps.*.minutes'  => 'nullable|integer|min:0|max:180',
            'steps.*.text'     => 'nullable|string|max:5000',
            'slides'           => 'nullable|array|max:' . LessonPlan::MAX_SLIDES,
            'slides.*.title'   => 'nullable|string|max:255',
            'slides.*.points'  => 'nullable|string|max:3000',
            'slides.*.notes'   => 'nullable|string|max:3000',
        ], [], ['steps.*.title' => 'step', 'steps.*.minutes' => 'minutes', 'steps.*.text' => 'step', 'slides.*.title' => 'slide title', 'slides.*.points' => 'slide', 'slides.*.notes' => 'notes']);

        $lesson->update(['title' => $data['title'], 'minutes' => $data['minutes'], 'content' => LessonPlan::tidy($data), 'checked_by' => Auth::id(), 'checked_at' => now()]);

        return redirect()->route('lesson-plans.edit', [$subject, $gradeLevel, $lesson])->with('success', 'Lesson saved. You can print it and show its slides.');
    }

    public function destroy(Subject $subject, GradeLevel $gradeLevel, int $lesson)
    {
        $this->find($subject, $gradeLevel, $lesson)->delete();

        return redirect()->route('lesson-plans', [$subject, $gradeLevel])->with('success', 'Lesson deleted.');
    }

    public function print(Subject $subject, GradeLevel $gradeLevel, int $lesson)
    {
        return $this->checked('lesson-plans.print', $subject, $gradeLevel, $lesson);
    }

    public function slides(Subject $subject, GradeLevel $gradeLevel, int $lesson)
    {
        return $this->checked('lesson-plans.slides', $subject, $gradeLevel, $lesson);
    }

    private function checked(string $view, Subject $subject, GradeLevel $gradeLevel, int $lesson)
    {
        $lesson = $this->find($subject, $gradeLevel, $lesson);

        return $lesson->checked_at
            ? view($view, ['subject' => $subject, 'gradeLevel' => $gradeLevel, 'lesson' => $lesson])
            : redirect()->route('lesson-plans.edit', [$subject, $gradeLevel, $lesson])->with('error', 'Read the lesson and save it first.');
    }

    private function find(Subject $subject, GradeLevel $gradeLevel, int $lesson): LessonPlan
    {
        $this->ensureTeaches($subject, $gradeLevel);

        return $this->lessons($subject, $gradeLevel)->findOrFail($lesson);
    }

    private function lessons(Subject $subject, GradeLevel $gradeLevel)
    {
        return LessonPlan::where('subject_id', $subject->id)->where('grade_level_id', $gradeLevel->id);
    }

    private function topics(Subject $subject, GradeLevel $gradeLevel)
    {
        return SyllabusTopic::syllabus($subject->id, $gradeLevel->id)->pluck('title', 'id');
    }
}
