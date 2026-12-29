<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Scholarship;
use App\Models\Student;
use App\Services\ChallanUpdate;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** The school's scholarships, and which students hold them. */
class ScholarshipController extends Controller
{
    public function index()
    {
        return view('fees.scholarships', [
            'scholarships' => Scholarship::where('institution_id', Auth::user()->institution_id)
                ->withCount(['students' => fn ($q) => $q->forStaff(Auth::user())])
                ->orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function show(Scholarship $scholarship)
    {
        $this->ensureSameInstitution($scholarship->institution_id);

        return view('fees.scholarship', [
            'scholarship' => $scholarship,
            'holders'     => $scholarship->students()->forStaff(Auth::user())->with(['user', 'gradeLevel'])->get()->sortBy('user.name'),
            'students'    => Student::forStaff(Auth::user())->where('status', 'active')->with(['user', 'gradeLevel'])->get()->sortBy('user.name'),
        ]);
    }

    public function store(Request $request)
    {
        $scholarship = Scholarship::create($this->validated($request) + ['institution_id' => Auth::user()->institution_id]);

        return redirect()->route('admin.fees.scholarships.show', $scholarship)->with('success', 'Scholarship added. Now choose the students who get it.');
    }

    public function update(Request $request, Scholarship $scholarship)
    {
        $this->ensureSameInstitution($scholarship->institution_id);
        $scholarship->update($this->validated($request, $scholarship) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Scholarship saved. It applies to new challans only.');
    }

    public function destroy(Scholarship $scholarship)
    {
        $this->ensureSameInstitution($scholarship->institution_id);
        $this->ensureWholeSchool();

        if ($scholarship->students()->exists()) {
            return back()->with('error', "Students still have {$scholarship->name}. Remove it from them first, or untick Active to stop it for everyone.");
        }
        $scholarship->delete();

        return redirect()->route('admin.fees.scholarships')->with('success', 'Scholarship deleted.');
    }

    /** Give a scholarship to one or more students. Giving it again changes its months. */
    public function give(Request $request, ChallanUpdate $challans)
    {
        $data = $request->validate([
            'scholarship_id' => ['required', $this->existsInInstitution('scholarships')],
            'student_ids'    => 'required|array',
            'student_ids.*'  => ['distinct', $this->existsInScope('students')],
            'from'           => 'required|date_format:Y-m',
            'until'          => 'nullable|date_format:Y-m|after_or_equal:from',
            'update_unpaid'  => 'boolean',
        ], [
            'scholarship_id.required' => 'Choose a scholarship.',
            'student_ids.required'    => 'Choose at least one student.',
            'until.after_or_equal'    => 'The last month cannot be before the first month.',
        ]);

        $scholarship = Scholarship::find($data['scholarship_id']);
        $months      = [
            'awarded_date' => "{$data['from']}-01",
            'expiry_date'  => isset($data['until']) ? Carbon::createFromFormat('!Y-m', $data['until'])->endOfMonth()->toDateString() : null,
        ];
        $earlier = $scholarship->students()->whereKey($data['student_ids'])->get()->mapWithKeys(fn ($student) => [$student->id => $student->pivot->awarded_date]);
        $scholarship->students()->syncWithoutDetaching(array_fill_keys($data['student_ids'], $months));
        $given = "{$scholarship->name} given to " . count($data['student_ids']) . ' student(s).';

        if (!$request->boolean('update_unpaid')) {
            return back()->with('success', "{$given} It applies to new challans only.");
        }

        $from    = Carbon::createFromFormat('!Y-m', $data['from']);
        $students = Student::whereKey($data['student_ids'])->get();
        $changed  = $students
            // Months it used to cover are included, so moving the first month later takes it off them.
            ->sum(fn (Student $student) => $challans->apply($student, $from->min($earlier[$student->id] ?? $from), fees: false));

        return back()->with('success', "{$given} {$changed} unpaid bill(s) changed, and new ones will follow it."
            . ($students->count() === 1 ? $challans->leftAlone($students->first(), $from) : ''));
    }

    public function remove(Scholarship $scholarship, Student $student)
    {
        $this->ensureSameInstitution($scholarship->institution_id);
        $this->ensureInScope($student);
        $scholarship->students()->detach($student);

        return back()->with('success', "{$scholarship->name} removed from {$student->name}. Challans already made keep it. To change unpaid ones too, save the student's fee arrangement.");
    }

    private function validated(Request $request, ?Scholarship $scholarship = null): array
    {
        $this->ensureWholeSchool();

        $data = $request->validate([
            'name'        => ['required', 'string', 'max:100', Rule::unique('scholarships')->where('institution_id', Auth::user()->institution_id)->ignore($scholarship)],
            'kind'        => ['required', Rule::in(array_keys(Scholarship::KINDS))],
            'value'       => ['required', 'numeric', 'decimal:0,2', 'min:0.01', $request->input('kind') === 'percent' ? 'max:100' : 'max:99999999'],
            'description' => 'nullable|string|max:500',
        ]);

        return [
            'name'             => $data['name'],
            'description'      => $data['description'] ?? null,
            'discount_percent' => $data['kind'] === 'percent' ? $data['value'] : 0,
            'discount_amount'  => $data['kind'] === 'amount' ? $data['value'] : 0,
        ];
    }

    /** The list is shared by every campus, so it is not for someone who sees one campus. */
    private function ensureWholeSchool(): void
    {
        abort_if(Auth::user()->campus_id, 403);
    }
}
