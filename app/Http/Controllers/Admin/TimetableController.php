<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\ClassSection;
use App\Models\Lesson;
use App\Models\Period;
use App\Models\Semester;
use App\Models\Teacher;
use App\Services\Timetable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** The office's timetable builder, school days and bell times. */
class TimetableController extends Controller
{
    public function index(Request $request)
    {
        $user     = Auth::user();
        $semester = Semester::currentFor($user->institution_id);
        $sections = ClassSection::forStaff($user)->where('academic_year_id', $semester?->academic_year_id)->with(['gradeLevel', 'campus'])->get()
            ->sortBy([['gradeLevel.order', 'asc'], ['name', 'asc']])->values();
        $section  = $request->query('section') ? $sections->firstWhere('id', (int) $request->query('section')) ?? abort(404) : $sections->first();
        $courses  = $section ? $section->courses()->where('semester_id', $semester->id)->with(['subject', 'teacher.user'])->get() : collect();

        return view('timetable.edit', [
            'semester' => $semester,
            'sections' => $sections,
            'section'  => $section,
            'courses'  => $courses,
            'periods'  => $section ? Period::where('campus_id', $section->campus_id)->orderBy('starts_at')->get() : collect(),
            'days'     => $user->institution->schoolDays(),
            'lessons'  => Lesson::whereIn('course_id', $courses->modelKeys())->get()->keyBy(fn ($lesson) => "{$lesson->day}.{$lesson->period_id}"),
            'teachers' => Teacher::where('institution_id', $user->institution_id)->workingAt($user->campus_id)->with('user')->get()->sortBy('user.name'),
        ]);
    }

    public function update(Request $request, ClassSection $section, Timetable $timetable)
    {
        $this->ensureInScope($section);
        $semester = Semester::currentFor($section->institution_id);
        abort_unless($semester && $semester->academic_year_id === $section->academic_year_id, 404);

        $data = $request->validate([
            'week'                 => 'required|array',
            'week.*'               => 'array',
            'week.*.*.course_id'   => 'nullable|integer',
            'week.*.*.room'        => 'nullable|string|max:50',
        ]);
        $timetable->save($section, $semester, array_intersect_key($data['week'], $section->institution->schoolDays()));

        return redirect()->route('admin.timetable', ['section' => $section->id])->with('success', 'Timetable saved.');
    }

    public function teacher(Teacher $teacher)
    {
        $this->ensureSameInstitution($teacher->institution_id);
        abort_unless(Teacher::workingAt(Auth::user()->campus_id)->whereKey($teacher->id)->exists(), 403);

        return view('timetable.show', ['title' => $teacher->name, 'lessons' => Lesson::whereIn('course_id', $teacher->courses()->select('id'))->current(), 'by' => 'teacher']);
    }

    // ── Bell times ─────────────────────────────────────────────────────────────

    public function periods()
    {
        $campuses = $this->campuses();

        return view('timetable.periods', [
            'campuses' => $campuses,
            'periods'  => Period::whereIn('campus_id', $campuses->modelKeys())->orderBy('starts_at')->get()->groupBy('campus_id'),
            'days'     => Auth::user()->institution->schoolDays(),
        ]);
    }

    public function storePeriod(Request $request, Timetable $timetable)
    {
        $data   = $request->validate(['campus_id' => ['required', Rule::in($this->campuses()->modelKeys())]] + $this->periodRules());
        $period = new Period(['is_break' => $request->boolean('is_break')] + $data);
        $timetable->ensurePeriodFits($period);
        $period->save();

        return back()->with('success', 'Period added.');
    }

    public function updatePeriod(Request $request, Period $period, Timetable $timetable)
    {
        $this->ensureCampus($period);
        $timetable->updatePeriod($period, $request->validate($this->periodRules()));

        return back()->with('success', 'Period saved.');
    }

    public function destroyPeriod(Period $period)
    {
        $this->ensureCampus($period);

        if ($period->lessons()->exists()) {
            return back()->withErrors(['period' => "{$period->name} has lessons, so it cannot be deleted."]);
        }
        $period->delete();

        return back()->with('success', 'Period deleted.');
    }

    public function updateDays(Request $request)
    {
        $data = $request->validate(['days' => 'required|array', 'days.*' => ['distinct', Rule::in(array_keys(Lesson::DAYS))]], ['days.required' => 'Choose at least one day.']);
        $days = collect($data['days'])->map(fn ($day) => (int) $day)->sort()->values();

        $used = Lesson::whereNotIn('day', $days)->whereHas('course.classSection', fn ($q) => $q->where('institution_id', Auth::user()->institution_id))
            ->whereHas('course.semester', fn ($q) => $q->where('is_current', true))->value('day');
        if ($used) {
            return back()->withErrors(['days' => Lesson::DAYS[$used] . ' still has lessons. Remove them from the timetable first.']);
        }
        Auth::user()->institution->update(['school_days' => $days->all()]);

        return back()->with('success', 'School days saved.');
    }

    private function periodRules(): array
    {
        return [
            'name'      => 'required|string|max:30',
            'starts_at' => 'required|date_format:H:i',
            'ends_at'   => 'required|date_format:H:i|after:starts_at',
        ];
    }

    private function ensureCampus(Period $period): void
    {
        abort_unless($this->campuses()->contains('id', $period->campus_id), 403);
    }
}
