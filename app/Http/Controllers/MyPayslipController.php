<?php

namespace App\Http\Controllers;

use App\Models\Payslip;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/** A member of staff's own payslips. Drafts stay in the office. */
class MyPayslipController extends Controller
{
    public function index()
    {
        abort_unless(Auth::user()->isStaff(), 403);

        return view('payroll.mine', [
            'slips' => Payslip::where('user_id', Auth::id())->where('status', '!=', 'draft')->latest('month')->paginate(24),
        ]);
    }

    public function show(Payslip $payslip)
    {
        $user      = Auth::user();
        $isManager = $user->can('payroll.manage') && User::forStaff($user)->whereKey($payslip->user_id)->exists();
        abort_unless($isManager || ($payslip->user_id === $user->id && $payslip->status !== 'draft'), 403);

        return view('payroll.print', ['slip' => $payslip->load('user.role', 'user.campus', 'user.teacher', 'institution')]);
    }
}
