<?php

namespace App\Http\Controllers;

use App\Models\ClassSection;
use App\Models\DailyAttendance;
use App\Services\ClassRegister;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The daily class register, for class teachers and office staff with attendance.manage. */
class ClassRegisterController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['date' => 'nullable|date|before_or_equal:today']);
        $date = $request->date('date') ?? today();
        $user = Auth::user();
        abort_unless($user->can('attendance.manage') || $user->isTeacher(), 403);

        $sections = ClassSection::query()
            ->when($user->can('attendance.manage'),
                fn ($q) => $q->forStaff($user),
                fn ($q) => $q->where('class_teacher_id', $user->teacher?->id ?? 0))
            ->whereHas('academicYear', fn ($q) => $q->where('is_current', true))
            ->with(['gradeLevel', 'campus', 'classTeacher.user'])
            ->withCount(['enrollments as students_count' => fn ($q) => $q->where('status', 'active')->select(DB::raw('count(distinct student_id)'))])
            ->get()
            ->sortBy([['gradeLevel.order', 'asc'], ['name', 'asc']]);

        $counts = DailyAttendance::whereIn('class_section_id', $sections->modelKeys())->whereDate('date', $date)
            ->get(['class_section_id', 'status'])
            ->groupBy('class_section_id')
            ->map->countBy('status');

        return view('attendance.index', compact('sections', 'counts', 'date'));
    }

    public function show(Request $request, ClassSection $section, ClassRegister $register)
    {
        $this->authorizeSection($section);
        $request->validate(['date' => ['nullable', ...$this->dateRules($section)]]);
        $date = $request->date('date') ?? today()->min($section->academicYear->end_date);

        return view('attendance.register', [
            'section'  => $section,
            'date'     => $date,
            'students' => $register->students($section, $date, $date),
            'records'  => DailyAttendance::where('class_section_id', $section->id)->whereDate('date', $date)->get()->keyBy('student_id'),
        ]);
    }

    public function save(Request $request, ClassSection $section, ClassRegister $register)
    {
        $this->authorizeSection($section);
        $data = $request->validate([
            'date'      => ['required', ...$this->dateRules($section)],
            'status'    => 'required|array',
            'status.*'  => Rule::in(array_keys(DailyAttendance::STATUSES)),
            'remarks'   => 'nullable|array',
            'remarks.*' => 'nullable|string|max:255',
        ], ['status.required' => 'There are no students to mark.']);

        $date    = Carbon::parse($data['date'])->startOfDay();
        $alerted = $register->save($section, $date, $data['status'], $data['remarks'] ?? [], Auth::user());

        return redirect()->route('attendance.register', ['section' => $section, 'date' => $date->toDateString()])
            ->with('success', "Register saved for {$date->format('d M Y')}." . ($alerted ? " Parents of {$alerted} absent student(s) were alerted." : ''));
    }

    public function month(Request $request, ClassSection $section, ClassRegister $register)
    {
        $this->authorizeSection($section);
        $request->validate(['month' => 'nullable|date_format:Y-m']);
        $month    = Carbon::createFromFormat('!Y-m', $request->query('month') ?? today()->format('Y-m'));
        $students = $register->students($section, $month, $month->copy()->endOfMonth());
        $records  = DailyAttendance::where('class_section_id', $section->id)
            ->whereDate('date', '>=', $month)->whereDate('date', '<=', $month->copy()->endOfMonth())
            ->orderBy('date')->get();

        return view('attendance.month', [
            'section'  => $section,
            'month'    => $month,
            'students' => $students,
            'days'     => $records->pluck('date')->unique(fn (Carbon $date) => $date->toDateString())->values(),
            'marks'    => $records->groupBy('student_id')->map(fn ($rows) => $rows->mapWithKeys(fn ($row) => [$row->date->toDateString() => $row->status])),
        ]);
    }

    private function dateRules(ClassSection $section): array
    {
        $year = $section->academicYear;

        return ['date', 'before_or_equal:today', 'after_or_equal:' . $year->start_date->toDateString(), 'before_or_equal:' . $year->end_date->toDateString()];
    }

    private function authorizeSection(ClassSection $section): void
    {
        $user = Auth::user();

        abort_unless(
            ($user->can('attendance.manage') && $section->isInScopeOf($user))
                || ($user->teacher && $section->class_teacher_id === $user->teacher->id),
            403
        );
    }
}
