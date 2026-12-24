<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CoveredTopic;
use App\Models\SyllabusTopic;
use App\Models\WeeklyPlan;
use App\Services\TeachingProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Weekly plans and coverage: teachers fill in their own courses, and the office reads all of them. */
class TeachingPlanController extends Controller
{
    public function index(TeachingProgress $progress)
    {
        $user = Auth::user();
        abort_unless($user->can('academics.manage') || $user->isTeacher(), 403);

        $courses = Course::whereHas('semester', fn ($q) => $q->where('is_current', true))
            ->when($user->can('academics.manage'),
                fn ($q) => $q->whereHas('classSection', fn ($q) => $q->forStaff($user)),
                fn ($q) => $q->where('teacher_id', $user->teacher?->id ?? 0))
            ->with(['subject', 'classSection.gradeLevel', 'teacher.user'])->get()
            ->sortBy([['classSection.gradeLevel.order', 'asc'], ['classSection.name', 'asc'], ['subject.name', 'asc']])->values();

        return view('teaching-plan.index', ['courses' => $courses, 'progress' => $progress->of($courses)]);
    }

    public function show(Request $request, Course $course)
    {
        abort_unless($this->canEdit($course) || (Auth::user()->can('academics.manage') && $course->classSection->isInScopeOf(Auth::user())), 403);
        $request->validate(['week' => 'nullable|date']);
        $week  = $this->week($course, $request->date('week') ?? today());
        $plans = $course->weeklyPlans()->with('topics:id')->orderBy('week')->get();

        return view('teaching-plan.show', [
            'course'   => $course->load(['subject', 'classSection.gradeLevel', 'teacher.user', 'semester']),
            'canEdit'  => $this->canEdit($course),
            'week'     => $week,
            'previous' => $this->week($course, $week->copy()->subWeek()),
            'next'     => $this->week($course, $week->copy()->addWeek()),
            'plan'     => $plans->first(fn (WeeklyPlan $plan) => $plan->week->isSameDay($week)),
            'topics'   => $this->syllabus($course)->get(),
            'covered'  => CoveredTopic::where('class_section_id', $course->class_section_id)->get()->keyBy('syllabus_topic_id'),
            // The weeks each topic is planned for.
            'weeks'    => $plans->flatMap(fn (WeeklyPlan $plan) => $plan->topics->map(fn ($topic) => ['topic' => $topic->id, 'week' => $plan->week]))
                ->groupBy('topic')->map->pluck('week'),
        ]);
    }

    public function update(Request $request, Course $course)
    {
        abort_unless($this->canEdit($course), 403);
        $data = $request->validate([
            'week'      => 'required|date',
            'notes'     => 'nullable|string|max:5000',
            'planned'   => 'nullable|array',
            'planned.*' => 'integer',
            'covered'   => 'nullable|array',
            'covered.*' => 'integer',
        ]);
        $week     = $this->week($course, Carbon::parse($data['week']));
        $syllabus = $this->syllabus($course)->pluck('id');
        $planned  = $syllabus->intersect($data['planned'] ?? []);
        $covered  = $syllabus->intersect($data['covered'] ?? []);

        DB::transaction(function () use ($course, $week, $syllabus, $planned, $covered, $data) {
            // Locked so pressing Save twice cannot add the same week twice.
            Course::whereKey($course->id)->lockForUpdate()->first();
            $plan = $course->weeklyPlans()->whereDate('week', $week)->first() ?? new WeeklyPlan(['course_id' => $course->id, 'week' => $week]);

            if ($planned->isEmpty() && blank($data['notes'] ?? null)) {
                $plan->exists && $plan->delete();
            } else {
                $plan->fill(['notes' => $data['notes'] ?? null])->save();
                $plan->topics()->sync($planned);
            }

            CoveredTopic::where('class_section_id', $course->class_section_id)->whereIn('syllabus_topic_id', $syllabus->diff($covered))->delete();
            // Topics already covered keep their date. Filling in an old week uses that week's last day.
            CoveredTopic::insertOrIgnore($covered->map(fn (int $id) => [
                'class_section_id' => $course->class_section_id, 'syllabus_topic_id' => $id,
                'covered_on' => today()->min($week->copy()->addDays(6))->toDateString(), 'created_at' => now(), 'updated_at' => now(),
            ])->values()->all());
        });

        return redirect()->route('teaching-plan.show', ['course' => $course, 'week' => $week->toDateString()])
            ->with('success', "Plan saved for the week of {$week->format('d M Y')}.");
    }

    private function canEdit(Course $course): bool
    {
        return Auth::user()->teacher !== null && $course->teacher_id === Auth::user()->teacher->id;
    }

    /** The Monday of a day's week, kept inside the course's term. */
    private function week(Course $course, Carbon $day): Carbon
    {
        return $day->copy()->max($course->semester->start_date)->min($course->semester->end_date)->startOfWeek(Carbon::MONDAY);
    }

    private function syllabus(Course $course)
    {
        return SyllabusTopic::syllabus($course->subject_id, $course->classSection->grade_level_id);
    }
}
