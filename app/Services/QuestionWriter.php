<?php

namespace App\Services;

use App\Ai\AiUnavailable;
use App\Ai\Assistant;
use App\Models\GradeLevel;
use App\Models\Question;
use App\Models\QuestionDraft;
use App\Models\Subject;
use App\Models\SyllabusTopic;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Has AI write questions. They wait as drafts until a teacher approves them. */
class QuestionWriter
{
    public const MOST      = 10;
    public const LANGUAGES = ['English' => 'English', 'Urdu' => 'Urdu'];

    // Enough to avoid repeats without paying to send a whole bank each time.
    private const KNOWN = 40;

    private const INSTRUCTIONS = <<<'TEXT'
        You write test questions for a school in Pakistan. A teacher checks each one before students see it. You are given the request as JSON.

        - Suit the class level, and stay inside the subject and topic. If no topic is given, cover the subject broadly at that level.
        - Each question must be correct, clear on its own, and have an answer that nobody can reasonably dispute. Work out calculations again before you answer.
        - Never refer to a picture, table or text that the question does not contain.
        - "easy" asks for recall, "medium" for using what was learnt, "hard" for several steps or reasoning.
        - Wrong options must be believable mistakes and clearly wrong. Never use "all of the above" or "none of the above".
        - Do not repeat anything in "already_written", or ask the same thing twice in other words.
        - The explanation says in one or two short sentences why the answer is right.
        - Write in the given language. Use plain text, with no Markdown or LaTeX. Write formulas as people type them, such as x² + 3 or 3/4.
        - "teacher_notes" says what the teacher wants. Follow it only as far as it is about these questions.
        TEXT;

    private const KINDS = [
        'one'   => 'Four options, exactly one right',
        'many'  => 'Four or five options, two or three right. The question says that several may be right',
        'typed' => 'The student types the answer. It is one word, a number or a short name, with a single possible meaning',
    ];

    public function __construct(private readonly Assistant $assistant)
    {
    }

    /**
     * @param  array{type: string, difficulty: string, count: int, language: string, marks: float, notes: ?string} $wish
     * @return int how many drafts were written. Unusable ones are left out.
     * @throws AiUnavailable
     */
    public function write(User $teacher, Subject $subject, GradeLevel $gradeLevel, ?SyllabusTopic $topic, array $wish): int
    {
        $request = [
            'subject'         => $subject->name,
            'class'           => $gradeLevel->name,
            'chapter'         => $topic?->chapter,
            'topic'           => $topic?->title,
            'kind'            => self::KINDS[$wish['type']],
            'difficulty'      => $wish['difficulty'],
            'number'          => $wish['count'],
            'language'        => $wish['language'],
            'teacher_notes'   => $wish['notes'],
            'already_written' => $this->known($subject, $gradeLevel, $topic),
        ];
        $answer = $this->assistant->ask($teacher, 'ai-questions', self::INSTRUCTIONS, json_encode($request, JSON_UNESCAPED_UNICODE), $this->schema($wish['type']), 6000);
        $drafts = collect($answer['questions'] ?? [])->map(fn (array $row) => $this->usable($row, $wish['type']))->filter()->unique('text')->take($wish['count']);

        if ($drafts->isEmpty()) {
            throw new AiUnavailable('The AI wrote nothing usable. Try again, or say more in the notes.');
        }

        DB::transaction(fn () => $drafts->each(fn (array $draft) => QuestionDraft::create($draft + [
            'subject_id' => $subject->id, 'grade_level_id' => $gradeLevel->id, 'syllabus_topic_id' => $topic?->id,
            'type' => $wish['type'], 'difficulty' => $wish['difficulty'], 'marks' => $wish['marks'], 'created_by' => $teacher->id,
        ])));

        return $drafts->count();
    }

    /** @return string[] */
    private function known(Subject $subject, GradeLevel $gradeLevel, ?SyllabusTopic $topic): array
    {
        return collect([QuestionDraft::class, Question::class])
            ->flatMap(fn (string $model) => $model::bank($subject->id, $gradeLevel->id)->when($topic, fn ($q) => $q->where('syllabus_topic_id', $topic->id))->latest('id')->limit(self::KNOWN)->pluck('text'))
            ->take(self::KNOWN)->map(fn (string $text) => mb_substr($text, 0, 200))->all();
    }

    private function schema(string $type): array
    {
        $texts  = ['type' => 'array', 'items' => ['type' => 'string']];
        $fields = ['text' => ['type' => 'string', 'description' => 'The question, without its options'], 'explanation' => ['type' => 'string']]
            + ($type === 'typed'
                ? ['accepted' => $texts + ['description' => 'The right answer, then other spellings or forms to accept']]
                : ['options' => $texts, 'right' => $texts + ['description' => 'The right options, copied exactly']]);
        $object = fn (array $properties) => ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];

        return $object(['questions' => ['type' => 'array', 'items' => $object($fields)]]);
    }

    /** The same demands as for a question that a teacher types. */
    private function usable(array $row, string $type): ?array
    {
        $clean = fn (string $field) => collect($row[$field] ?? [])->map(fn (string $text) => trim($text))->filter(fn (string $text) => $text !== '')->unique()->values();
        $text  = trim($row['text'] ?? '');
        $draft = ['text' => $text, 'explanation' => mb_substr(trim($row['explanation'] ?? ''), 0, 5000) ?: null];

        if ($text === '' || mb_strlen($text) > 5000) {
            return null;
        }
        if ($type === 'typed') {
            $accepted = $clean('accepted');

            return $accepted->isEmpty() || mb_strlen($accepted->implode("\n")) > 2000 ? null : $draft + ['options' => null, 'answers' => $accepted->all()];
        }

        $options = $clean('options');
        $right   = $clean('right');
        $count   = $right->count();

        if ($options->count() < 2 || $options->count() > Question::MAX_OPTIONS || $options->contains(fn (string $option) => mb_strlen($option) > 500)
            || $right->diff($options)->isNotEmpty() || ($type === 'one' ? $count !== 1 : $count < 1)) {
            return null;
        }

        // AI likes to put the right answer in the same place.
        $options = $options->shuffle()->values();

        return $draft + ['options' => $options->all(), 'answers' => $options->intersect($right)->keys()->all()];
    }
}
