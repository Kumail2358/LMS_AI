<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CoveredTopic;
use App\Models\SyllabusTopic;
use App\Models\WeeklyPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** How far courses are through their syllabus. */
class TeachingProgress
{
    /**
     * @param  Collection<int, Course> $courses with their class sections loaded
     * @return array<int, array{total: int, covered: int, late: int, planned: bool}> by course id. "late" counts
     *         topics planned for a week that is over and still not covered, and "planned" is about this week.
     */
    public function of(Collection $courses): array
    {
        $monday  = today()->startOfWeek(Carbon::MONDAY);
        $topics  = SyllabusTopic::whereIn('subject_id', $courses->pluck('subject_id')->unique())->get(['id', 'subject_id', 'grade_level_id'])
            ->groupBy(fn (SyllabusTopic $topic) => "{$topic->subject_id}.{$topic->grade_level_id}");
        $covered = CoveredTopic::whereIn('class_section_id', $courses->pluck('class_section_id')->unique())->get(['class_section_id', 'syllabus_topic_id'])->groupBy('class_section_id');
        $plans   = WeeklyPlan::whereIn('course_id', $courses->pluck('id'))->whereDate('week', '<=', $monday)->with('topics:id')->get()->groupBy('course_id');

        return $courses->mapWithKeys(function (Course $course) use ($monday, $topics, $covered, $plans) {
            $syllabus = ($topics["{$course->subject_id}.{$course->classSection->grade_level_id}"] ?? collect())->pluck('id');
            $done     = $syllabus->intersect(($covered[$course->class_section_id] ?? collect())->pluck('syllabus_topic_id'));
            [$past, $now] = ($plans[$course->id] ?? collect())->partition(fn (WeeklyPlan $plan) => $plan->week->lt($monday));

            return [$course->id => [
                'total'   => $syllabus->count(),
                'covered' => $done->count(),
                'late'    => $past->pluck('topics')->flatten()->pluck('id')->unique()->intersect($syllabus)->diff($done)->count(),
                'planned' => $now->isNotEmpty(),
            ]];
        })->all();
    }
}
