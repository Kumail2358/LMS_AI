<?php

namespace App\Services;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\DailyAttendance;
use App\Models\ExamPaper;
use App\Models\User;
use App\Support\SavedState;
use Illuminate\Support\Carbon;

/**
 * Saves registers, diary entries and marks that were written without internet. Sending one twice does no harm.
 * If someone else changed the same thing meanwhile, nothing is saved and the writer is asked which one to keep.
 */
class OfflineEntries
{
    public function __construct(private ClassRegister $register, private ClassDiary $diary, private ExamMarks $marks) {}

    /** @return ?string null when saved, or what someone else did meanwhile */
    public function saveRegister(ClassSection $section, Carbon $date, array $statuses, array $remarks, string $seen, bool $replace, User $by): ?string
    {
        $records = DailyAttendance::where('class_section_id', $section->id)->whereDate('date', $date)->get();
        $now     = SavedState::ofRegister($records);
        $members = $section->activeStudentIds()->all();
        $sent    = collect($statuses)->only($members)->map(fn (string $status, int $id) => [$status, $remarks[$id] ?? null])->sortKeys()->all();

        // A student who left the class meanwhile can still be in what is saved.
        if (array_intersect_key($now, $sent) === $sent) {
            return null;
        }
        if (!$replace && SavedState::code($now) !== $seen) {
            $last   = $records->sortByDesc('updated_at')->first();
            $absent = $records->where('status', 'absent')->count();

            return $last ? $this->changedBy(User::find($last->recorded_by), $last->updated_at) . " It has {$absent} absent."
                : 'The register was cleared meanwhile.';
        }
        $this->register->save($section, $date, $statuses, $remarks, $by);

        return null;
    }

    public function saveDiary(Course $course, Carbon $date, ?string $classwork, ?string $homework, string $seen, bool $replace, User $by): ?string
    {
        $entry = $this->diary->entries(collect([$course]), $date)->first();
        $now   = SavedState::ofDiary($entry);
        $sent  = filled($classwork) || filled($homework) ? [$classwork, $homework] : [];

        if ($now === $sent) {
            return null;
        }
        if (!$replace && SavedState::code($now) !== $seen) {
            return $entry ? $this->changedBy($entry->writer, $entry->updated_at) : 'The entry was removed meanwhile.';
        }
        $this->diary->save($by, $date, [$course->id => compact('classwork', 'homework')]);

        return null;
    }

    /** @param int[] $listed the students the device knew about */
    public function saveMarks(ExamPaper $paper, ClassSection $section, array $marks, array $absent, array $listed, string $seen, bool $replace, User $by): ?string
    {
        $sitting = $paper->studentIds($section);
        $rows    = $paper->marks()->whereIn('student_id', $sitting)->get();
        $now     = SavedState::ofMarks($rows);
        $sent    = $sitting->intersect($listed)->filter(fn (int $id) => isset($absent[$id]) || isset($marks[$id]))
            ->mapWithKeys(fn (int $id) => [$id => isset($absent[$id]) ? null : (float) $marks[$id]])->sortKeys()->all();

        if ($now === $sent) {
            return null;
        }
        if (!$replace && SavedState::code($now) !== $seen) {
            $last = $rows->sortByDesc('updated_at')->first();

            return $last ? $this->changedBy(User::find($last->entered_by), $last->updated_at) : 'The marks were removed meanwhile.';
        }
        $this->marks->save($paper, $section, $marks, $absent, $by, $listed);

        return null;
    }

    private function changedBy(?User $user, ?Carbon $at): string
    {
        return 'Already saved' . ($user ? " by {$user->name}" : '') . ($at ? " on {$at->format('d M, H:i')}" : '') . ', and it is different from yours.';
    }
}
