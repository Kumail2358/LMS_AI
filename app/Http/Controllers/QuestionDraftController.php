<?php

namespace App\Http\Controllers;

use App\Ai\AiUnavailable;
use App\Ai\Assistant;
use App\Http\Controllers\Concerns\ValidatesQuestions;
use App\Models\GradeLevel;
use App\Models\Question;
use App\Models\QuestionDraft;
use App\Models\Subject;
use App\Models\SyllabusTopic;
use App\Services\QuestionWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Questions written by AI, waiting for a teacher. Whoever may use a bank may check its drafts. */
class QuestionDraftController extends Controller
{
    use ValidatesQuestions;

    public function index(Subject $subject, GradeLevel $gradeLevel, Assistant $assistant)
    {
        $this->ensureTeaches($subject, $gradeLevel);

        return view('question-bank.drafts', [
            'subject'    => $subject,
            'gradeLevel' => $gradeLevel,
            'assistant'  => $assistant,
            'topics'     => $this->topics($subject, $gradeLevel),
            'drafts'     => QuestionDraft::bank($subject->id, $gradeLevel->id)->with('topic')->latest('id')->paginate(25),
        ]);
    }

    public function store(Request $request, Subject $subject, GradeLevel $gradeLevel, QuestionWriter $writer)
    {
        $this->ensureTeaches($subject, $gradeLevel);
        $data = $request->validate([
            'syllabus_topic_id' => ['nullable', Rule::in($this->topics($subject, $gradeLevel)->keys())],
            'type'              => ['required', Rule::in(array_keys(Question::TYPES))],
            'difficulty'        => ['required', Rule::in(array_keys(Question::DIFFICULTIES))],
            'language'          => ['required', Rule::in(array_keys(QuestionWriter::LANGUAGES))],
            'count'             => 'required|integer|min:1|max:' . QuestionWriter::MOST,
            'marks'             => 'required|numeric|min:0.5|max:100',
            'notes'             => 'nullable|string|max:3000',
        ]);
        set_time_limit(120);

        try {
            $written = $writer->write(Auth::user(), $subject, $gradeLevel, SyllabusTopic::find($data['syllabus_topic_id'] ?? null), [
                'count' => (int) $data['count'], 'marks' => (float) $data['marks'], 'notes' => $data['notes'] ?? null] + $data);
        } catch (AiUnavailable $problem) {
            return $this->back($subject, $gradeLevel)->withInput()->with('error', $problem->getMessage());
        }

        return $this->back($subject, $gradeLevel)->withInput()
            ->with('success', "{$written} draft(s) ready" . ($written < $data['count'] ? ", of {$data['count']} asked for" : '') . '. Check each one before you approve it.');
    }

    public function edit(Subject $subject, GradeLevel $gradeLevel, QuestionDraft $draft)
    {
        $this->ensureDraft($draft, $subject, $gradeLevel);

        return view('question-bank.form', ['subject' => $subject, 'gradeLevel' => $gradeLevel, 'question' => $draft, 'topics' => $this->topics($subject, $gradeLevel)]);
    }

    /** Approve it with changes. */
    public function update(Request $request, Subject $subject, GradeLevel $gradeLevel, QuestionDraft $draft)
    {
        $this->ensureDraft($draft, $subject, $gradeLevel);
        $draft->approve(Auth::user(), $this->validatedQuestion($request, $subject, $gradeLevel));

        return $this->back($subject, $gradeLevel)->with('success', 'Question added to the bank.');
    }

    public function approve(Subject $subject, GradeLevel $gradeLevel, QuestionDraft $draft)
    {
        $this->ensureDraft($draft, $subject, $gradeLevel);
        $draft->approve(Auth::user());

        return $this->back($subject, $gradeLevel)->with('success', 'Question added to the bank.');
    }

    public function destroy(Subject $subject, GradeLevel $gradeLevel, QuestionDraft $draft)
    {
        $this->ensureDraft($draft, $subject, $gradeLevel);
        $draft->delete();

        return $this->back($subject, $gradeLevel)->with('success', 'Draft deleted.');
    }

    private function topics(Subject $subject, GradeLevel $gradeLevel)
    {
        return SyllabusTopic::syllabus($subject->id, $gradeLevel->id)->pluck('title', 'id');
    }

    private function back(Subject $subject, GradeLevel $gradeLevel)
    {
        return redirect()->route('question-bank.drafts', [$subject, $gradeLevel]);
    }

    private function ensureDraft(QuestionDraft $draft, Subject $subject, GradeLevel $gradeLevel): void
    {
        $this->ensureTeaches($subject, $gradeLevel);
        abort_unless($draft->subject_id === $subject->id && $draft->grade_level_id === $gradeLevel->id, 404);
    }
}
