<?php

namespace App\Services;

use App\Models\Course;
use App\Models\DiaryEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Reads and saves what a teacher writes in the class diary. */
class ClassDiary
{
    /** The teacher's courses this term. */
    public function coursesOf(User $user): Collection
    {
        return Course::where('teacher_id', $user->teacher?->id ?? 0)
            ->whereHas('semester', fn ($q) => $q->where('is_current', true))
            ->with(['subject', 'classSection.gradeLevel', 'lessons'])->get()
            ->sortBy([['classSection.gradeLevel.order', 'asc'], ['classSection.name', 'asc'], ['subject.name', 'asc']])->values();
    }

    /** @return Collection<int, DiaryEntry> by course id */
    public function entries(Collection $courses, Carbon $date): Collection
    {
        return DiaryEntry::whereIn('course_id', $courses->pluck('id'))->whereDate('date', $date)->with('writer')->get()->keyBy('course_id');
    }

    /** @param array<int, array{classwork?: ?string, homework?: ?string}> $texts by course id. Courses that are not the teacher's are left out. */
    public function save(User $teacher, Carbon $date, array $texts): void
    {
        $courses = $this->coursesOf($teacher);
        $entries = $this->entries($courses, $date);

        DB::transaction(function () use ($courses, $entries, $texts, $date, $teacher) {
            foreach ($courses as $course) {
                if (!isset($texts[$course->id])) {
                    continue;
                }
                $text = ['classwork' => $texts[$course->id]['classwork'] ?? null, 'homework' => $texts[$course->id]['homework'] ?? null];

                if (!array_filter($text, 'filled')) {
                    $entries->get($course->id)?->delete();
                } elseif ($text !== $entries->get($course->id)?->only('classwork', 'homework')) {
                    // In one step, so pressing Save twice cannot fail on the second entry.
                    DiaryEntry::upsert([$text + ['course_id' => $course->id, 'date' => $date->toDateString(), 'written_by' => $teacher->id]],
                        ['course_id', 'date'], ['classwork', 'homework', 'written_by']);
                }
            }
        });
    }
}
