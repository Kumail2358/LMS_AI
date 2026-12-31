<?php

namespace App\Http\Controllers;

use App\Models\ClassSection;
use App\Models\DiaryEntry;
use App\Models\Semester;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\ClassDiary;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/** The class diary: teachers write it, students and parents read it, and the office sees what is missing. */
class DiaryController extends Controller
{
    public function __construct(private readonly ClassDiary $diary)
    {
    }

    public function index(Request $request)
    {
        $request->validate(['date' => 'nullable|date|before_or_equal:today']);
        $date = $request->date('date') ?? today();
        $user = Auth::user();

        if ($user->can('academics.manage')) {
            return $this->office($request, $user, $date);
        }
        if ($user->isTeacher()) {
            $courses = $this->diary->coursesOf($user);

            return view('diary.write', [
                'date'    => $date,
                'courses' => $courses,
                'entries' => $this->diary->entries($courses, $date),
                'plans'   => $user->can('feature', 'teaching-plan')
                    ? WeeklyPlan::whereIn('course_id', $courses->pluck('id'))->whereDate('week', $date->copy()->startOfWeek(Carbon::MONDAY))->with('topics')->get()->keyBy('course_id')
                    : collect(),
            ]);
        }
        abort_unless($user->isStudent() || $user->isParent(), 403);

        return $this->family($request, $date);
    }

    public function save(Request $request)
    {
        $user = Auth::user();
        abort_unless($user->isTeacher(), 403);
        $semester = Semester::currentFor($user->institution_id) ?? abort(403, 'The school has no current semester.');

        $data = $request->validate([
            'date'                => ['required', 'date', 'before_or_equal:today', 'after_or_equal:' . $semester->start_date->toDateString()],
            'entries'             => 'required|array',
            'entries.*'           => 'array',
            'entries.*.classwork' => 'nullable|string|max:2000',
            'entries.*.homework'  => 'nullable|string|max:2000',
        ], [
            'entries.required'    => 'You have no courses to write about.',
            'date.after_or_equal' => "Choose a day in {$semester->name}.",
        ], ['entries.*.classwork' => 'classwork', 'entries.*.homework' => 'homework']);

        $date = Carbon::parse($data['date'])->startOfDay();
        $this->diary->save($user, $date, $data['entries']);

        return redirect()->route('diary', ['date' => $date->toDateString()])->with('success', "Diary saved for {$date->format('d M Y')}.");
    }

    private function office(Request $request, User $user, Carbon $date)
    {
        $sections = ClassSection::forStaff($user)
            ->whereHas('academicYear', fn ($q) => $q->where('is_current', true))
            ->with(['gradeLevel', 'courses' => fn ($q) => $q->whereHas('semester', fn ($q) => $q->where('is_current', true))->with(['subject', 'teacher.user'])])
            ->get()->sortBy([['gradeLevel.order', 'asc'], ['name', 'asc']])->values();
        $entries = $this->diary->entries($sections->pluck('courses')->flatten(), $date);

        return view('diary.office', [
            'date'     => $date,
            'sections' => $sections,
            'entries'  => $entries,
            'section'  => $sections->firstWhere('id', (int) $request->query('section')) ?? $sections->first(),
        ]);
    }

    private function family(Request $request, Carbon $date)
    {
        [$children, $student] = $this->chosenStudent($request);
        $from = $date->copy()->startOfWeek(Carbon::MONDAY);

        $days = DiaryEntry::whereIn('course_id', $student ? $student->courses()->pluck('courses.id') : [])
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $from->copy()->endOfWeek(Carbon::SUNDAY))
            ->with(['course.subject', 'writer'])->get()
            ->sortBy('course.subject.name')
            ->groupBy(fn (DiaryEntry $entry) => $entry->date->toDateString())->sortKeysDesc();

        return view('diary.week', compact('children', 'student', 'from', 'days'));
    }
}
