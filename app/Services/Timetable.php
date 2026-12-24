<?php

namespace App\Services;

use App\Models\ClassSection;
use App\Models\Institution;
use App\Models\Lesson;
use App\Models\Period;
use App\Models\Semester;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Saves timetables and keeps teachers, rooms and classes from being in two places at once. */
class Timetable
{
    /**
     * Replace a class's week. Nothing is saved if any lesson clashes.
     *
     * @param array<int, array<int, array{course_id: ?int, room: ?string}>> $week by day, then period id
     */
    public function save(ClassSection $section, Semester $semester, array $week): void
    {
        DB::transaction(function () use ($section, $semester, $week) {
            $this->lock($section->institution_id);

            $courses = $section->courses()->where('semester_id', $semester->id)->with(['subject', 'teacher.user', 'classSection'])->get()->keyBy('id');
            $periods = Period::where('campus_id', $section->campus_id)->where('is_break', false)->get()->keyBy('id');
            $lessons = collect();

            foreach ($week as $day => $cells) {
                foreach ($cells as $periodId => $cell) {
                    if (empty($cell['course_id'])) {
                        continue;
                    }
                    if (!isset($courses[$cell['course_id']], $periods[$periodId])) {
                        throw ValidationException::withMessages(['week' => 'A course or period on this page has changed. Reload it and try again.']);
                    }
                    $lesson = new Lesson(['course_id' => $cell['course_id'], 'period_id' => $periodId, 'day' => $day, 'room' => $cell['room'] ?? null]);
                    $lessons->push($lesson->setRelation('course', $courses[$cell['course_id']])->setRelation('period', $periods[$periodId]));
                }
            }

            Lesson::whereIn('course_id', $courses->keys())->delete();
            $this->ensureNoClash($lessons, $this->lessonsOf($semester));
            $lessons->each->save();
        });
    }

    /** Change a period's name or times, unless that would put someone in two places at once. */
    public function updatePeriod(Period $period, array $data): void
    {
        DB::transaction(function () use ($period, $data) {
            $this->lock($period->campus->institution_id);
            $period->fill($data);
            $this->ensurePeriodFits($period);
            $period->save();

            $moved = Lesson::where('period_id', $period->id)->with('course.semester')->get();
            foreach ($moved->pluck('course.semester')->unique('id') as $semester) {
                $all = $this->lessonsOf($semester);
                $this->ensureNoClash($all->where('period_id', $period->id), $all->where('period_id', '!=', $period->id));
            }
        });
    }

    public function ensurePeriodFits(Period $period): void
    {
        $other = Period::where('campus_id', $period->campus_id)->whereKeyNot($period->id ?? 0)->get()->first(fn (Period $other) => $other->overlaps($period));

        if ($other) {
            throw ValidationException::withMessages(['starts_at' => "This overlaps with {$other->name} ({$other->starts_at} to {$other->ends_at})."]);
        }
    }

    /** @return Collection<int, Lesson> every lesson of the school in a semester */
    private function lessonsOf(Semester $semester): Collection
    {
        return Lesson::whereHas('course', fn ($q) => $q->where('semester_id', $semester->id))
            ->with(['period', 'course.subject', 'course.teacher.user', 'course.classSection.gradeLevel'])->get();
    }

    private function ensureNoClash(Collection $new, Collection $existing): void
    {
        $byDay    = $existing->groupBy('day');
        $problems = collect();

        foreach ($new as $lesson) {
            foreach ($byDay[$lesson->day] ?? [] as $other) {
                // Campuses keep their own bell times, so times are compared, not period numbers.
                if (!$lesson->period->overlaps($other->period)) {
                    continue;
                }

                $what = match (true) {
                    $lesson->course->teacher_id === $other->course->teacher_id => $lesson->course->teacher->name . ' is teaching',
                    $this->sameRoom($lesson, $other)                           => "Room {$lesson->place} is taken by",
                    default                                                    => null,
                };
                if ($what) {
                    $class = $other->course->classSection;
                    $problems->push(Lesson::DAYS[$lesson->day] . ", {$lesson->period->name}: {$what} {$other->course->subject->name} in {$class->gradeLevel?->name} {$class->name}.");
                }
            }
        }

        if ($problems->isNotEmpty()) {
            throw ValidationException::withMessages(['week' => $problems->unique()->all()]);
        }
    }

    private function sameRoom(Lesson $a, Lesson $b): bool
    {
        return $a->place && $b->place
            && $a->course->classSection->campus_id === $b->course->classSection->campus_id
            && mb_strtolower(trim($a->place)) === mb_strtolower(trim($b->place));
    }

    /** One timetable change at a time per school, so two people cannot book the same teacher. */
    private function lock(int $institutionId): void
    {
        Institution::whereKey($institutionId)->lockForUpdate()->first();
    }
}
