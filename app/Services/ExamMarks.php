<?php

namespace App\Services;

use App\Models\ClassSection;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamPaper;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Who may enter the marks of a paper, and how they are saved. */
class ExamMarks
{
    public function mayEnter(User $user, ExamPaper $paper, ClassSection $section): bool
    {
        return ($user->can('exams.manage') && $section->isInScopeOf($user))
            || ($user->teacher && $paper->courses($section)->where('teacher_id', $user->teacher->id)->exists());
    }

    /** Once families can see results, only the office may change them. */
    public function isLocked(Exam $exam, User $user): bool
    {
        return $exam->results_published_at && $user->cannot('exams.manage');
    }

    public static function rules(ExamPaper $paper): array
    {
        return [
            'marks'   => 'nullable|array',
            'marks.*' => 'nullable|numeric|min:0|max:' . $paper->total_marks,
            'absent'  => 'nullable|array',
        ];
    }

    /**
     * @param array<int, mixed> $marks  by student id
     * @param array<int, mixed> $absent has the id of every student who was absent
     * @param ?int[] $only the students to save, when the list may be older than the class. Null saves the whole class.
     */
    public function save(ExamPaper $paper, ClassSection $section, array $marks, array $absent, User $by, ?array $only = null): void
    {
        DB::transaction(function () use ($paper, $section, $marks, $absent, $by, $only) {
            $total    = ExamPaper::whereKey($paper->id)->lockForUpdate()->value('total_marks');
            $students = $paper->studentIds($section);

            foreach ($only === null ? $students : $students->intersect($only) as $id) {
                $missed = isset($absent[$id]);
                $mark   = $missed ? null : ($marks[$id] ?? null);
                if ($mark > $total) {
                    throw ValidationException::withMessages(['marks' => 'The total marks were just changed. Check the marks again.']);
                }

                // An empty box means not marked yet, which is not the same as absent.
                $missed || $mark !== null
                    ? $paper->marks()->updateOrCreate(['student_id' => $id], ['marks' => $mark, 'entered_by' => $by->id])
                    : ExamMark::where('exam_paper_id', $paper->id)->where('student_id', $id)->delete();
            }
        });
    }
}
