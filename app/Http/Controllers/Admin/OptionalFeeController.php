<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassFee;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Student;
use App\Services\ChallanUpdate;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Turns optional fees, such as transport, on and off for the students of a class. */
class OptionalFeeController extends Controller
{
    public function index(Request $request)
    {
        $campuses = $this->campuses();
        $grades   = $this->grades();
        $campus   = $request->query('campus_id') ? $campuses->firstWhere('id', (int) $request->query('campus_id')) ?? abort(404) : $campuses->first();
        $grade    = $request->query('grade_level_id') ? $grades->firstWhere('id', (int) $request->query('grade_level_id')) ?? abort(404) : $grades->first();

        return view('fees.optional-fees', [
            'campuses' => $campuses,
            'campus'   => $campus,
            'grades'   => $grades,
            'grade'    => $grade,
            'fees'     => $this->optionalFees(),
            'amounts'  => ClassFee::where('campus_id', $campus->id)->where('grade_level_id', $grade?->id)->where('amount', '>', 0)->pluck('amount', 'fee_type_id'),
            'students' => Student::forStaff(Auth::user())->where('status', 'active')->where('campus_id', $campus->id)->where('grade_level_id', $grade?->id)
                ->with(['user', 'optionalFees'])->get()->sortBy('user.name'),
        ]);
    }

    public function update(Request $request, ChallanUpdate $challans)
    {
        $fees = $this->optionalFees()->modelKeys();
        $data = $request->validate([
            // Everyone on the page, because an unticked box is not sent.
            'student_ids'   => 'required|array',
            'student_ids.*' => ['distinct', $this->existsInScope('students')],
            'fees'          => 'nullable|array',
            'fees.*'        => 'array',
            'fees.*.*'      => Rule::in($fees),
            'update_from'   => 'nullable|date_format:Y-m',
        ]);
        $from = isset($data['update_from']) ? Carbon::createFromFormat('!Y-m', $data['update_from']) : null;

        [$students, $bills] = DB::transaction(function () use ($data, $fees, $from, $challans) {
            $students = $bills = 0;
            foreach (Student::whereKey($data['student_ids'])->with('optionalFees')->get() as $student) {
                $chosen = array_map('intval', $data['fees'][$student->id] ?? []);
                $now    = array_intersect($student->optionalFees->modelKeys(), $fees);
                if (!array_diff($chosen, $now) && !array_diff($now, $chosen)) {
                    continue;
                }
                $student->optionalFees()->sync($chosen);
                $students++;
                $bills += $from ? $challans->apply($student, $from, fees: true) : 0;
            }

            return [$students, $bills];
        });

        return back()->with('success', $students === 0 ? 'Nothing was changed.' : "Optional fees changed for {$students} student(s). "
            . ($from ? "{$bills} unpaid bill(s) changed, and new ones will follow it." : 'It applies to new challans only.'));
    }

    private function grades()
    {
        return GradeLevel::where('institution_id', Auth::user()->institution_id)->orderBy('order')->get();
    }

    private function optionalFees()
    {
        return FeeType::where('institution_id', Auth::user()->institution_id)->where('is_mandatory', false)->orderBy('id')->get();
    }
}
