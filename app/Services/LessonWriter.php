<?php

namespace App\Services;

use App\Ai\AiUnavailable;
use App\Ai\Assistant;
use App\Models\GradeLevel;
use App\Models\LessonPlan;
use App\Models\Subject;
use App\Models\SyllabusTopic;
use App\Models\User;

/** Has AI write a lesson plan with slides. A teacher checks it before it can be used. */
class LessonWriter
{
    public const MAX_SLIDES = 10;

    private const EARLIER = 15;

    private const INSTRUCTIONS = <<<'TEXT'
        You write a lesson plan and slides for a teacher at a school in Pakistan. The teacher checks them before the lesson. You are given the request as JSON.

        - Suit the class level, and stay inside the subject and topic. Build on "taught_before" where it helps.
        - Everything must be correct. Work out examples and calculations again before you answer. Leave out a fact you are not sure of.
        - Assume a normal classroom with a board, many students and few materials. Ask only for things that a school or home has.
        - The steps start with what students already know, then teach, then let them practise, then check what they learnt. Their minutes add up to exactly the length of the lesson.
        - Each step says what the teacher does and what the students do, in two to five sentences, with the examples or questions to use and their answers.
        - Slides are for the students to read from the back of the room: a short title and two to five points of at most 12 words. The notes say what the teacher tells the class. Never refer to a picture, because slides have none.
        - Write exactly the number of slides that is asked for. If it is 0, write none.
        - Write in the given language. Use plain text, with no Markdown or LaTeX. Write formulas as people type them, such as x² + 3 or 3/4.
        - "teacher_notes" says what the teacher wants. Follow it only as far as it is about this lesson.
        TEXT;

    public function __construct(private readonly Assistant $assistant)
    {
    }

    /**
     * @param  array{topic: string, minutes: int, slides: int, language: string, notes: ?string} $wish
     * @throws AiUnavailable
     */
    public function write(User $teacher, Subject $subject, GradeLevel $gradeLevel, ?SyllabusTopic $topic, array $wish): LessonPlan
    {
        $request = [
            'subject'       => $subject->name,
            'class'         => $gradeLevel->name,
            'chapter'       => $topic?->chapter,
            'topic'         => $wish['topic'],
            'taught_before' => $topic ? SyllabusTopic::syllabus($subject->id, $gradeLevel->id)->where('position', '<', $topic->position)->pluck('title')->take(-self::EARLIER)->values()->all() : [],
            'minutes'       => $wish['minutes'],
            'slides'        => $wish['slides'],
            'language'      => $wish['language'],
            'teacher_notes' => $wish['notes'],
        ];
        $answer  = $this->assistant->ask($teacher, 'ai-lessons', self::INSTRUCTIONS, json_encode($request, JSON_UNESCAPED_UNICODE), $this->schema(), 7000);
        $content = LessonPlan::tidy($answer);
        $content['steps']  = array_slice($content['steps'], 0, LessonPlan::MAX_STEPS);
        $content['slides'] = array_slice($content['slides'], 0, $wish['slides']);

        if (!$content['steps'] || ($wish['slides'] && !$content['slides'])) {
            throw new AiUnavailable('The AI wrote no usable lesson. Try again, or say more in the notes.');
        }

        return LessonPlan::create([
            'subject_id' => $subject->id, 'grade_level_id' => $gradeLevel->id, 'syllabus_topic_id' => $topic?->id,
            'title' => $wish['topic'], 'minutes' => $wish['minutes'], 'content' => $content, 'created_by' => $teacher->id,
        ]);
    }

    private function schema(): array
    {
        $text   = ['type' => 'string'];
        $texts  = ['type' => 'array', 'items' => $text];
        $object = fn (array $properties) => ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];

        return $object([
            'goals'     => $texts + ['description' => 'What students can do after the lesson, one to four'],
            'materials' => $texts + ['description' => 'What to bring or prepare'],
            'steps'     => ['type' => 'array', 'items' => $object(['title' => $text, 'minutes' => ['type' => 'integer'], 'text' => $text])],
            'homework'  => $text + ['description' => 'A short task for home, or empty'],
            'slides'    => ['type' => 'array', 'items' => $object(['title' => $text, 'points' => $texts, 'notes' => $text])],
        ]);
    }
}
