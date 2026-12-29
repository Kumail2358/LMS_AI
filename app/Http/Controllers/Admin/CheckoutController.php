<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The fee counter: find a student, pick vouchers, take the money. FeeController::recordGroupPayment saves it. */
class CheckoutController extends Controller
{
    public function __invoke(Request $request)
    {
        if ($request->filled('student')) {
            $student = Student::with(['user', 'gradeLevel', 'institution'])->findOrFail($request->integer('student'));
            $this->ensureInScope($student);

            return view('fees.checkout', [
                'student' => $student,
                'unpaid'  => Invoice::inPayingOrder($student->invoices()->unpaid()->withPaid()->with('feeType')->get()),
                // Set only on the page shown right after a payment.
                'paid'    => Payment::whereHas('invoice', fn ($q) => $q->where('student_id', $student->id))
                    ->find(session('receipt'))?->onReceipt()->load('invoice.feeType'),
            ]);
        }

        $search = trim((string) $request->string('search'));
        if ($search === '') {
            return view('fees.checkout', ['student' => null, 'found' => null]);
        }

        // A typed or scanned challan number goes straight to its student.
        $scanned = Student::forStaff(Auth::user())->whereHas('invoices', fn ($q) => $q->where('invoice_number', $search))->first();
        if ($scanned) {
            return redirect()->route('admin.fee-checkout', ['student' => $scanned->id]);
        }

        return view('fees.checkout', [
            'student' => null,
            'found'   => Student::forStaff(Auth::user())->search($search)
                ->with(['user', 'gradeLevel', 'guardians.user', 'invoices' => fn ($q) => $q->unpaid()->withPaid()])
                ->latest('id')->limit(20)->get(),
        ]);
    }
}
