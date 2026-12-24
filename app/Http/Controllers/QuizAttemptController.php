<?php

namespace App\Http\Controllers;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Taking a quiz, and looking at the marked work afterwards. */
class QuizAttemptController extends Controller
{
    /** The start page, or the questions once the student has started. */
    public function take(Quiz $quiz)
    {
        $attempt = $this->attempt($quiz, $student = $this->student($quiz));

        if ($attempt && !$attempt->takesAnswers()) {
            $attempt->finish();

            return redirect()->route('quiz-attempts.show', $attempt);
        }

        return $attempt
            ? view('quizzes.take', ['quiz' => $quiz->load('questions', 'course.subject'), 'attempt' => $attempt->setRelation('quiz', $quiz)])
            : view('quizzes.start', ['quiz' => $quiz->load('questions', 'course.subject'), 'student' => $student]);
    }

    public function start(Quiz $quiz)
    {
        $student = $this->student($quiz);

        $isOpen = DB::transaction(function () use ($quiz, $student) {
            // Locked, so the teacher cannot change the questions at the same moment.
            $quiz = Quiz::whereKey($quiz->id)->lockForUpdate()->first();
            if (!$quiz->isOpen()) {
                return false;
            }
            $ends = $quiz->minutes ? now()->addMinutes($quiz->minutes)->min($quiz->closes_at) : $quiz->closes_at;
            QuizAttempt::firstOrCreate(['quiz_id' => $quiz->id, 'student_id' => $student->id], ['started_at' => now(), 'ends_at' => $ends]);

            return true;
        });

        return $isOpen ? redirect()->route('quizzes.take', $quiz) : back()->withErrors(['quiz' => 'This quiz is not open now.']);
    }

    /** Called by the page after each change, so a lost connection does not lose the work. */
    public function save(Request $request, Quiz $quiz)
    {
        $attempt = $this->attempt($quiz, $this->student($quiz)) ?? abort(404);
        abort_unless($attempt->takesAnswers(), 409);
        $attempt->keep((array) $request->input('answers', []));

        return response()->noContent();
    }

    public function finish(Request $request, Quiz $quiz)
    {
        $attempt = $this->attempt($quiz, $this->student($quiz)) ?? abort(404);
        $attempt->keep((array) $request->input('answers', []));
        $attempt->finish();

        return redirect()->route('quiz-attempts.show', $attempt)->with('success', 'Your quiz is handed in.');
    }

    public function show(QuizAttempt $attempt)
    {
        $user    = Auth::user();
        $quiz    = $attempt->quiz->load('questions', 'course.subject', 'course.classSection');
        $isStaff = $this->canReadCourse($quiz->course);
        abort_unless($isStaff || $user->student?->id === $attempt->student_id
            || ($user->isParent() && $user->guardian?->students()->whereKey($attempt->student_id)->exists()), 403);

        if (!$attempt->submitted_at) {
            if ($attempt->takesAnswers()) {
                return $isStaff || $user->isParent()
                    ? back()->withErrors(['quiz' => 'The student is still working on this quiz.'])
                    : redirect()->route('quizzes.take', $quiz);
            }
            $attempt->finish();
        }

        return view('quizzes.result', [
            'quiz'        => $quiz,
            'attempt'     => $attempt->load('student.user'),
            'isStaff'     => $isStaff,
            'canMark'     => $this->teachesCourse($quiz->course),
            'showAnswers' => $isStaff || $quiz->showsAnswers(),
        ]);
    }

    /** The teacher corrects the automatic marks, such as for a typed answer with a small spelling mistake. */
    public function mark(Request $request, QuizAttempt $attempt)
    {
        abort_unless($this->teachesCourse($attempt->quiz->course), 403);
        abort_unless($attempt->submitted_at !== null, 409);
        $questions = $attempt->quiz->questions;
        $data = $request->validate(['marks' => 'required|array']
            + $questions->mapWithKeys(fn (QuizQuestion $question) => ["marks.{$question->id}" => "required|numeric|min:0|max:{$question->marks}"])->all(),
            [], $questions->mapWithKeys(fn (QuizQuestion $question) => ["marks.{$question->id}" => "marks for question {$question->position}"])->all());
        $attempt->setMarks($questions->mapWithKeys(fn (QuizQuestion $question) => [$question->id => (float) $data['marks'][$question->id]])->all());

        return back()->with('success', 'Marks saved.');
    }

    /** Lets the student take the quiz again from the start. */
    public function destroy(QuizAttempt $attempt)
    {
        abort_unless($this->teachesCourse($attempt->quiz->course), 403);
        $attempt->delete();

        return redirect()->route('quizzes.show', $attempt->quiz_id)->with('success', "{$attempt->student->user->name} can take the quiz again while it is open.");
    }

    private function student(Quiz $quiz): Student
    {
        $student = Auth::user()->student ?? abort(403);
        abort_unless($quiz->published_at && $student->courses()->wherePivot('status', 'active')->whereKey($quiz->course_id)->exists(), 403);

        return $student;
    }

    private function attempt(Quiz $quiz, Student $student): ?QuizAttempt
    {
        return $quiz->attempts()->where('student_id', $student->id)->first()?->setRelation('quiz', $quiz);
    }
}
