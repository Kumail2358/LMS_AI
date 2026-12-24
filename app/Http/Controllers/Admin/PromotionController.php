<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassSection;
use App\Models\Enrollment;
use App\Models\Student;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Moves a class section into the next academic year, or marks its students as finished. */
class PromotionController extends Controller
{
    public function show(Request $request)
    {
        $sections = ClassSection::forStaff(Auth::user())->with(['gradeLevel', 'academicYear', 'campus'])->get()
            ->sortBy([['academicYear.start_date', 'desc'], ['gradeLevel.order', 'asc'], ['name', 'asc']]);
        $from     = $sections->firstWhere('id', (int) $request->query('from'));

        return view('admin.promotion', [
            'sections' => $sections,
            'from'     => $from,
            'targets'  => $from ? $this->targets($from) : collect(),
            'students' => $from ? Student::whereIn('id', $from->activeStudentIds())->with('user')->get()->sortBy('user.name') : collect(),
        ]);
    }

    public function store(Request $request, ClassSection $classSection)
    {
        $this->ensureInScope($classSection);

        $data = $request->validate([
            'to'            => ['required', Rule::in(['alumni', ...$this->targets($classSection)->modelKeys()])],
            'student_ids'   => 'required|array',
            'student_ids.*' => ['distinct', Rule::in($classSection->activeStudentIds())],
        ], [
            'to.required'          => 'Choose where the students go.',
            'student_ids.required' => 'Choose at least one student.',
        ]);

        $ids    = collect($data['student_ids'])->map(fn ($id) => (int) $id);
        $target = $data['to'] === 'alumni' ? null : ClassSection::findOrFail($data['to']);

        DB::transaction(function () use ($classSection, $ids, $target) {
            Enrollment::where('class_section_id', $classSection->id)->whereIn('student_id', $ids)->where('status', 'active')->update(['status' => 'completed']);

            if ($target) {
                // Anyone already placed in the new year keeps that place.
                $moving = $ids->diff($target->studentIdsInYear());
                $target->addStudents($moving);
                Student::whereIn('id', $moving)->update(['grade_level_id' => $target->grade_level_id]);
            } else {
                Student::whereIn('id', $ids)->update(['status' => 'alumni']);
            }
        });

        return redirect()->route('admin.promotion', ['from' => $classSection->id])
            ->with('success', $ids->count() . ' student(s) ' . ($target ? "moved to {$target->name}." : 'marked as alumni.'));
    }

    /** Sections of a later academic year at the same campus. */
    private function targets(ClassSection $from): Collection
    {
        return ClassSection::where('campus_id', $from->campus_id)
            ->whereHas('academicYear', fn ($q) => $q->where('start_date', '>', $from->academicYear->start_date))
            ->with(['gradeLevel', 'academicYear'])
            ->get()
            ->sortBy('gradeLevel.order');
    }
}
