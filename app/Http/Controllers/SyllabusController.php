<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\GradeLevel;
use App\Models\Subject;
use App\Models\SyllabusTopic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The topics of one subject in one class. The office and the teachers who teach it can change them. */
class SyllabusController extends Controller
{
    private const MAX_TOPICS = 200;

    public function edit(Subject $subject, GradeLevel $gradeLevel)
    {
        $this->authorizeSyllabus($subject, $gradeLevel);

        return view('teaching-plan.syllabus', [
            'subject'    => $subject,
            'gradeLevel' => $gradeLevel,
            'topics'     => SyllabusTopic::syllabus($subject->id, $gradeLevel->id)->withCount('coverage')->get(),
        ]);
    }

    public function update(Request $request, Subject $subject, GradeLevel $gradeLevel)
    {
        $this->authorizeSyllabus($subject, $gradeLevel);
        $data = $request->validate([
            'topics'            => ['nullable', 'array', 'max:' . self::MAX_TOPICS],
            'topics.*.position' => 'required|integer|between:0,9999',
            'topics.*.chapter'  => 'nullable|string|max:100',
            'topics.*.title'    => 'required|string|max:255',
            'topics.*.remove'   => 'nullable|boolean',
            'new_chapter'       => 'nullable|string|max:100',
            'new_topics'        => 'nullable|string|max:20000',
        ], [], ['topics.*.position' => 'order', 'topics.*.chapter' => 'chapter', 'topics.*.title' => 'topic']);

        $new = collect(preg_split('/\R/u', $data['new_topics'] ?? ''))->map(fn (string $line) => trim($line))->filter(fn (string $line) => $line !== '')->values();
        if ($new->contains(fn (string $line) => mb_strlen($line) > 255)) {
            throw ValidationException::withMessages(['new_topics' => 'Write each topic on its own line, with at most 255 letters.']);
        }

        DB::transaction(function () use ($subject, $gradeLevel, $data, $new) {
            Subject::whereKey($subject->id)->lockForUpdate()->first();
            $topics = SyllabusTopic::syllabus($subject->id, $gradeLevel->id)->withCount('coverage')->get()->keyBy('id');

            foreach (array_intersect_key($data['topics'] ?? [], $topics->all()) as $id => $row) {
                $topic = $topics[$id];
                if (!empty($row['remove'])) {
                    if ($topic->coverage_count) {
                        throw ValidationException::withMessages(['topics' => "\"{$topic->title}\" has been taught, so it cannot be removed."]);
                    }
                    $topic->delete();
                    $topics->forget($id);
                } else {
                    $topic->fill(['position' => $row['position'], 'chapter' => $row['chapter'] ?? null, 'title' => $row['title']]);
                }
            }
            if ($topics->count() + $new->count() > self::MAX_TOPICS) {
                throw ValidationException::withMessages(['new_topics' => 'A syllabus holds at most ' . self::MAX_TOPICS . ' topics.']);
            }

            // Numbered again from 1, so there is always room to move a topic.
            $topics->sortBy([['position', 'asc'], ['id', 'asc']])->values()
                ->concat($new->map(fn (string $title) => new SyllabusTopic(['subject_id' => $subject->id, 'grade_level_id' => $gradeLevel->id, 'chapter' => $data['new_chapter'] ?? null, 'title' => $title])))
                ->each(function (SyllabusTopic $topic, int $index) {
                    $topic->position = $index + 1;
                    unset($topic->coverage_count);
                    $topic->save();
                });
        });

        return back()->with('success', 'Syllabus saved.');
    }

    private function authorizeSyllabus(Subject $subject, GradeLevel $gradeLevel): void
    {
        $user = Auth::user();
        $this->ensureSameInstitution($subject->institution_id);
        $this->ensureSameInstitution($gradeLevel->institution_id);

        abort_unless($user->can('academics.manage') || ($user->teacher && Course::where('teacher_id', $user->teacher->id)
            ->where('subject_id', $subject->id)
            ->whereHas('semester', fn ($q) => $q->where('is_current', true))
            ->whereHas('classSection', fn ($q) => $q->where('grade_level_id', $gradeLevel->id))->exists()), 403);
    }
}
