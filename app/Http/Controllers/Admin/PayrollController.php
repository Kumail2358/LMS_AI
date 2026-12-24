<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payslip;
use App\Models\User;
use App\Services\Payroll;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** The monthly payroll: prepare drafts, check them, make them final, then mark them paid. */
class PayrollController extends Controller
{
    private const ADJUSTMENT_ROWS = 4;

    public function __construct(private readonly Payroll $payroll)
    {
    }

    public function index(Request $request)
    {
        $month = $this->month($request);
        $slips = $this->payroll->payslips(Auth::user(), $month);

        return view('payroll.index', [
            'month'    => $month,
            'slips'    => $slips,
            'counts'   => $slips->countBy('status'),
            'unmarked' => $slips->where('status', 'draft')->filter(fn (Payslip $slip) => $slip->days['unmarked'] > 0),
            'noSalary' => User::forStaff(Auth::user())->staff()->where('is_active', true)->whereNotIn('id', DB::table('salaries')->select('user_id'))->count(),
        ]);
    }

    public function prepare(Request $request)
    {
        $month = $this->month($request);
        $count = $this->payroll->prepare(Auth::user(), $month);

        return $this->backTo($month)->with($count ? 'success' : 'error', $count
            ? "{$count} draft payslip(s) are ready to check."
            : 'There is nothing to prepare. Set salaries first, or this month is already final.');
    }

    public function finalise(Request $request)
    {
        $month  = $this->month($request);
        $result = $this->payroll->finalise(Auth::user(), $month);

        return $this->backTo($month)->with(...match (true) {
            (bool) $result['changed']  => ['error', 'Nothing was made final. Attendance, leave or a salary changed since the drafts were made, so check these again: ' . implode(', ', $result['changed']) . '.'],
            (bool) $result['negative'] => ['error', 'Nothing was made final. Deductions are more than the pay of: ' . implode(', ', $result['negative']) . '.'],
            $result['final'] === 0     => ['error', 'There are no drafts to make final.'],
            default                    => ['success', "{$result['final']} payslip(s) are final. Staff can see them now."],
        });
    }

    /** Mark final payslips as paid. The money itself is sent outside the app. */
    public function pay(Request $request)
    {
        $month = $this->month($request);
        $data  = $request->validate([
            'paid_on' => 'required|date|before_or_equal:today|after_or_equal:' . $month->toDateString(),
            'slips'   => 'required|array',
            'slips.*' => 'integer',
        ], ['slips.required' => 'Tick at least one person.']);

        $count = Payslip::whereIn('id', $data['slips'])->whereIn('user_id', User::forStaff(Auth::user())->select('id'))
            ->whereDate('month', $month)->where('status', 'final')
            ->update(['status' => 'paid', 'paid_on' => Carbon::parse($data['paid_on']), 'updated_by' => Auth::id()]);

        return $this->backTo($month)->with('success', "{$count} payslip(s) marked as paid.");
    }

    public function show(Payslip $payslip)
    {
        $this->authorizeSlip($payslip);

        return view('payroll.edit', ['slip' => $payslip, 'rows' => max(self::ADJUSTMENT_ROWS, count($payslip->adjustments) + 1), 'canEdit' => $this->mayEdit($payslip)]);
    }

    public function update(Request $request, Payslip $payslip)
    {
        $this->authorizeSlip($payslip);
        abort_unless($this->mayEdit($payslip), 403);
        $data = $request->validate([
            'adjustments'          => 'nullable|array|max:20',
            'adjustments.*.label'  => 'nullable|required_with:adjustments.*.amount|string|max:100',
            'adjustments.*.kind'   => 'nullable|in:add,take',
            'adjustments.*.amount' => 'nullable|required_with:adjustments.*.label|numeric|min:1|max:99999999',
        ], [
            'adjustments.*.label.required_with'  => 'Say what each amount is for.',
            'adjustments.*.amount.required_with' => 'Enter an amount for each line.',
        ]);

        $lines = collect($data['adjustments'] ?? [])->whereNotNull('amount')
            ->map(fn (array $line) => ['label' => $line['label'], 'amount' => round((float) $line['amount'], 2) * (($line['kind'] ?? 'add') === 'take' ? -1 : 1)])->values()->all();

        return DB::transaction(function () use ($payslip, $lines) {
            $this->payroll->lock($payslip->institution);
            if ($payslip->refresh()->status !== 'draft') {
                return back()->with('error', 'This payslip is final. Reopen it to change it.');
            }
            $payslip->fill(['adjustments' => $lines, 'updated_by' => Auth::id()])->addUp()->save();

            return back()->with('success', 'Payslip saved.');
        });
    }

    /** One step back: paid to final, or final to draft. */
    public function reopen(Payslip $payslip)
    {
        $this->authorizeSlip($payslip);
        abort_unless($this->mayEdit($payslip), 403);
        $to = ['paid' => 'final', 'final' => 'draft'][$payslip->status] ?? null;

        if ($to) {
            Payslip::whereKey($payslip->id)->where('status', $payslip->status)->update(['status' => $to, 'paid_on' => null, 'updated_by' => Auth::id()]);
        }

        return back()->with('success', 'The payslip is ' . strtolower(Payslip::STATUSES[$to ?? 'draft']) . ' again.');
    }

    /** A list for the bank or the cashier. */
    public function download(Request $request)
    {
        $month = $this->month($request);
        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Payroll');
        $sheet->fromArray(['Name', 'Role', 'Campus', 'Bank account', 'Status', 'Earnings', 'Deductions', 'Net pay']);

        foreach ($this->payroll->payslips(Auth::user(), $month) as $index => $slip) {
            $line = $index + 2;
            foreach ([$slip->user->name, $slip->user->role?->name, $slip->user->campus?->name, $slip->account, Payslip::STATUSES[$slip->status]] as $column => $text) {
                // As text, so account numbers keep every digit and no name can run as a formula.
                $sheet->setCellValueExplicit([$column + 1, $line], (string) $text, DataType::TYPE_STRING);
            }
            $sheet->fromArray([$slip->earnings, $slip->deductions, $slip->net], null, "F{$line}", true);
        }

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), "payroll-{$month->format('Y-m')}.xlsx");
    }

    private function month(Request $request): Carbon
    {
        $request->validate(['month' => 'nullable|date_format:Y-m|before_or_equal:' . today()->format('Y-m')]);

        return Carbon::createFromFormat('!Y-m', $request->input('month') ?? today()->format('Y-m'));
    }

    private function backTo(Carbon $month)
    {
        return redirect()->route('admin.payroll', ['month' => $month->format('Y-m')]);
    }

    private function authorizeSlip(Payslip $payslip): void
    {
        abort_unless(User::forStaff(Auth::user())->whereKey($payslip->user_id)->exists(), 403);
    }

    /** Nobody changes their own payslip, except an admin. */
    private function mayEdit(Payslip $payslip): bool
    {
        return Auth::user()->isAdmin() || $payslip->user_id !== Auth::id();
    }
}
