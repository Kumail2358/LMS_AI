<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\ClassFee;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\Student;
use App\Services\ChallanRun;
use App\Services\ChallanUpdate;
use App\Services\MonthlyChallans;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Class fees, the monthly challan run, late fine rules and each student's fee arrangement. */
class ChallanController extends Controller
{
    // ── Class fees ─────────────────────────────────────────────────────────────

    public function classFees(Request $request)
    {
        $campus = $this->campus($request->query('campus_id'));

        return view('fees.class-fees', [
            'campus'      => $campus,
            'campuses'    => $this->campuses(),
            'gradeLevels' => $this->gradeLevels(),
            'feeTypes'    => $this->feeTypes(),
            'amounts'     => ClassFee::where('campus_id', $campus->id)->get()->groupBy('grade_level_id')->map->pluck('amount', 'fee_type_id'),
        ]);
    }

    public function updateClassFees(Request $request)
    {
        $request->validate([
            'campus_id'   => ['required', Rule::in($this->campuses()->modelKeys())],
            'amounts'     => 'required|array',
            'amounts.*.*' => 'nullable|numeric|min:0|max:99999999',
        ], ['amounts.*.*' => 'Every amount must be a number, 0 or more.']);

        $campusId = $request->integer('campus_id');

        DB::transaction(function () use ($request, $campusId) {
            // Loop over the school's own grades and fee types, so ids from another school are ignored.
            foreach ($this->gradeLevels() as $grade) {
                foreach ($this->feeTypes() as $type) {
                    $key    = ['campus_id' => $campusId, 'grade_level_id' => $grade->id, 'fee_type_id' => $type->id];
                    $amount = $request->input("amounts.{$grade->id}.{$type->id}");

                    if ((float) $amount > 0) {
                        ClassFee::updateOrCreate($key, ['amount' => $amount]);
                    } else {
                        ClassFee::where($key)->delete();
                    }
                }
            }
        });

        return redirect()->route('admin.fees.classes', ['campus_id' => $campusId])->with('success', 'Class fees saved. They apply to new challans only.');
    }

    // ── Monthly run ────────────────────────────────────────────────────────────

    public function index()
    {
        $runs = Invoice::forStaff(Auth::user())->whereNotNull('billing_month')
            ->selectRaw("campus_id, billing_month, count(*) as challans, sum(net_amount) as billed, sum(case when status = 'paid' then 1 else 0 end) as paid")
            ->groupBy('campus_id', 'billing_month')
            ->orderByDesc('billing_month')
            ->with('campus')
            ->limit(24)
            ->get();

        return view('fees.challans', [
            'school'      => Auth::user()->institution,
            'runs'        => $runs,
            'campuses'    => $this->campuses(),
            'gradeLevels' => $this->gradeLevels(),
            'feeTypes'    => $this->feeTypes(),
        ]);
    }

    public function store(Request $request, ChallanRun $run)
    {
        $data = $request->validate([
            'campus_id'         => ['required', Rule::in($this->campuses()->modelKeys())],
            'month'             => 'required|date_format:Y-m',
            'due_date'          => 'required|date|after_or_equal:today',
            'fee_type_ids'      => 'required|array',
            'fee_type_ids.*'    => Rule::in($this->feeTypes()->modelKeys()),
            'grade_level_ids'   => 'required|array',
            'grade_level_ids.*' => Rule::in($this->gradeLevels()->modelKeys()),
        ], [
            'fee_type_ids.required'    => 'Choose at least one fee.',
            'grade_level_ids.required' => 'Choose at least one class.',
        ]);

        try {
            $result = $run->create(Campus::find($data['campus_id']), Carbon::createFromFormat('!Y-m', $data['month']), Carbon::parse($data['due_date']), $data['fee_type_ids'], $data['grade_level_ids']);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['month' => 'Someone else is creating challans for this month. Try again in a moment.']);
        }

        $message = "{$result['created']} challan(s) created."
            . ($result['skipped'] ? " {$result['skipped']} student(s) already had one for this month." : '')
            . ($result['unpriced'] ? " {$result['unpriced']} student(s) were left out because their class has no amount for these fees." : '')
            . ($result['classless'] ? " {$result['classless']} student(s) were left out because they have no class. Set it on the student's Edit page." : '');

        return back()->with($result['created'] ? 'success' : 'error', $message);
    }

    /** Whether challans are made by themselves every month. This is for the whole school, not one campus. */
    public function updateAutomatic(Request $request)
    {
        abort_if(Auth::user()->campus_id, 403);

        $data = $request->validate([
            'automatic'        => 'required|boolean',
            'challan_day'      => 'required|integer|min:1|max:28',
            'challan_due_days' => 'required|integer|min:1|max:60',
        ]);

        $school = Auth::user()->institution;
        $next   = $school->next_challans_on;

        if (!$data['automatic']) {
            $next = null;
        } elseif ($next?->day !== (int) $data['challan_day']) {
            $next = MonthlyChallans::nextDate((int) $data['challan_day']);
        }
        $school->update(['next_challans_on' => $next, 'challan_due_days' => $data['challan_due_days']]);

        return back()->with('success', $next
            ? "Challans will be created every month. The next ones, for {$next->format('F Y')}, are created on {$next->format('M d, Y')}."
            : 'Challans are no longer created automatically.');
    }

    /** Undo a run that was wrong. Anything with a payment stays. */
    public function destroy(Request $request)
    {
        $data = $request->validate([
            'campus_id' => ['required', Rule::in($this->campuses()->modelKeys())],
            'month'     => 'required|date_format:Y-m',
        ]);

        $run     = fn () => Invoice::where('campus_id', $data['campus_id'])->whereDate('billing_month', "{$data['month']}-01");
        $deleted = $run()->whereDoesntHave('payments')->delete();
        $kept    = $run()->count();

        return back()->with('success', "{$deleted} challan(s) deleted." . ($kept ? " {$kept} with payments were kept." : ''));
    }

    public function print(Request $request)
    {
        $data = $request->validate([
            'campus_id'      => ['required', Rule::in($this->campuses()->modelKeys())],
            'month'          => 'required|date_format:Y-m',
            'grade_level_id' => 'nullable|integer',
        ]);

        $invoices = Invoice::where('campus_id', $data['campus_id'])->whereDate('billing_month', "{$data['month']}-01")->unpaid()
            ->when($data['grade_level_id'] ?? null, fn ($q, $id) => $q->whereHas('student', fn ($q) => $q->where('grade_level_id', $id)))
            ->get();

        return view('fees.challan-print', Invoice::printData($invoices));
    }

    // ── Late fines ─────────────────────────────────────────────────────────────

    public function settings()
    {
        return view('fees.settings', ['school' => Auth::user()->institution]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'late_fine_type'       => 'required|in:none,fixed,per_day',
            'late_fine_amount'     => 'required_unless:late_fine_type,none|nullable|numeric|min:0|max:99999999',
            'late_fine_max'        => 'nullable|numeric|min:0|max:99999999',
            'late_fine_grace_days' => 'nullable|integer|min:0|max:365',
            'challan_note'         => 'nullable|string|max:1000',
        ]);

        $school = Auth::user()->institution;
        $data['late_fine_amount']     ??= 0;
        $data['late_fine_grace_days'] ??= 0;

        // Families are not fined for bills that were already due before the school had a rule.
        if ($data['late_fine_type'] === 'none') {
            $data['late_fine_from'] = null;
        } elseif ($school->late_fine_type === 'none') {
            $data['late_fine_from'] = today();
        }

        $school->update($data);

        return back()->with('success', 'Fee settings saved.');
    }

    public function applyLateFines()
    {
        $count = Invoice::applyLateFines(Auth::user()->institution);

        return back()->with('success', "Late fines are up to date. {$count} invoice(s) changed.");
    }

    // ── One student ────────────────────────────────────────────────────────────

    public function updateArrangement(Request $request, Student $student, ChallanUpdate $challans)
    {
        $this->ensureInScope($student);

        $data = $request->validate([
            'tuition_discount_percent' => 'nullable|numeric|min:0|max:100',
            'fee_discount_percent' => 'nullable|numeric|min:0|max:100',
            'optional_fee_ids'     => 'nullable|array',
            'optional_fee_ids.*'   => Rule::in($this->feeTypes()->where('is_mandatory', false)->modelKeys()),
            'update_from'          => 'nullable|date_format:Y-m',
        ]);

        $student->update([
            'tuition_discount_percent' => $data['tuition_discount_percent'] ?? 0,
            'fee_discount_percent'     => $data['fee_discount_percent'] ?? 0,
        ]);
        $note = $student->tuition_discount_percent > 0 && !$this->feeTypes()->contains('is_tuition', true)
            ? ' No fee is marked as tuition yet, so the tuition discount takes nothing off. Mark it on the Fee Types page.' : '';
        $student->optionalFees()->sync($data['optional_fee_ids'] ?? []);

        if (!isset($data['update_from'])) {
            return back()->with('success', 'Fee arrangement saved. It applies to new challans only.' . $note);
        }
        $changed = $challans->apply($student, Carbon::createFromFormat('!Y-m', $data['update_from']), fees: true);

        return back()->with('success', "Fee arrangement saved. {$changed} unpaid bill(s) changed, and new ones will follow it."
            . $challans->leftAlone($student, Carbon::createFromFormat('!Y-m', $data['update_from'])) . $note);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function campus(mixed $id): Campus
    {
        $campuses = $this->campuses();

        return $id ? $campuses->firstWhere('id', (int) $id) ?? abort(404) : $campuses->first();
    }

    private function gradeLevels()
    {
        return GradeLevel::where('institution_id', Auth::user()->institution_id)->orderBy('order')->get();
    }

    private function feeTypes()
    {
        return FeeType::where('institution_id', Auth::user()->institution_id)->orderBy('id')->get();
    }
}
