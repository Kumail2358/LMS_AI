<?php

namespace App\Services;

use App\Models\ClassSection;
use App\Models\DailyAttendance;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Student;
use Illuminate\Support\Collection;

/** Works out report cards for a class section in one exam. */
class ReportCards
{
    /** @return Collection<int, array> cards by student id, in name order */
    public function forSection(Exam $exam, ClassSection $section): Collection
    {
        $school  = $section->institution;
        $papers  = $exam->papers()->where('grade_level_id', $section->grade_level_id)->with('subject')->get()->sortBy('subject.name')->values();
        $sitting = $papers->mapWithKeys(fn ($paper) => [$paper->id => $paper->studentIds($section)->flip()]);
        $marks   = ExamMark::whereIn('exam_paper_id', $papers->modelKeys())->get()->groupBy('student_id')->map->keyBy('exam_paper_id');
        $ids     = $sitting->flatMap(fn (Collection $students) => $students->keys())->unique();
        $days    = DailyAttendance::whereIn('student_id', $ids)
            ->whereHas('classSection', fn ($q) => $q->where('academic_year_id', $exam->academic_year_id))
            ->get(['student_id', 'status'])->groupBy('student_id');

        $cards = Student::whereIn('id', $ids)->with(['user', 'gradeLevel', 'guardians.user'])->get()->sortBy('user.name')
            ->keyBy('id')
            ->map(function (Student $student) use ($papers, $sitting, $marks, $days, $school) {
                $rows = $papers->filter(fn ($paper) => $sitting[$paper->id]->has($student->id))->map(function ($paper) use ($student, $marks, $school) {
                    $mark = $marks[$student->id][$paper->id] ?? null;

                    return [
                        'paper'   => $paper,
                        'entered' => $mark !== null,
                        'marks'   => $mark?->marks,
                        'grade'   => $mark?->marks === null ? null : $school->gradeFor($mark->marks / $paper->total_marks * 100),
                        'passed'  => $mark?->marks !== null && $mark->marks >= $paper->pass_marks,
                    ];
                })->values();

                $entered = $rows->where('entered', true);
                $total   = $entered->sum(fn ($row) => $row['paper']->total_marks);
                $percent = $total > 0 ? round($entered->sum('marks') / $total * 100, 2) : null;

                return [
                    'student'    => $student,
                    'rows'       => $rows,
                    'obtained'   => $entered->sum('marks'),
                    'total'      => $total,
                    'percent'    => $percent,
                    'grade'      => $percent === null ? null : $school->gradeFor($percent),
                    'complete'   => $entered->count() === $rows->count(),
                    'passed'     => $rows->every('passed', true),
                    'attendance' => DailyAttendance::rate(($days[$student->id] ?? collect())->pluck('status')),
                ];
            });

        // Equal percentages share a position, and the next one is skipped: 1, 2, 2, 4.
        $percents = $cards->pluck('percent')->filter(fn ($percent) => $percent !== null);

        return $cards->map(fn (array $card) => $card + [
            'position' => $card['percent'] === null ? null : $percents->filter(fn ($percent) => $percent > $card['percent'])->count() + 1,
            'of'       => $percents->count(),
        ]);
    }

    /** The section whose card a student gets for an exam. */
    public function sectionOf(Exam $exam, Student $student): ?ClassSection
    {
        return $exam->sections()
            ->whereHas('enrollments', fn ($q) => $q->where('student_id', $student->id)->where('status', '!=', 'dropped'))
            ->latest('id')->first();
    }
}
