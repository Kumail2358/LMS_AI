<?php

namespace App\Http\Controllers\Concerns;

use App\Models\GradeLevel;
use App\Models\Question;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Reads the form in question-bank/form.blade.php. */
trait ValidatesQuestions
{
    private function validatedQuestion(Request $request, Subject $subject, GradeLevel $gradeLevel): array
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
}
