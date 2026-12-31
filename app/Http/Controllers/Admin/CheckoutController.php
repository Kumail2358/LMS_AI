<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Services\ReceiptBook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The fee counter: find a student, pick vouchers for them and their brothers and sisters, take the money. FeeController::recordGroupPayment saves it. */
class CheckoutController extends Controller
{
    public function __invoke(Request $request, ReceiptBook $book)
    {
        if ($request->filled('student')) {
            $student = Student::with(['user', 'gradeLevel', 'institution'])->findOrFail($request->integer('student'));
            $this->ensureInScope($student);

            // The chosen child first, then the others who owe something.
            $family = $student->siblings()->forStaff(Auth::user())->whereHas('invoices', fn ($q) => $q->unpaid())
                ->with(['user', 'gradeLevel'])->orderBy('id')->get()->prepend($student);
            $unpaid = Invoice::whereIn('student_id', $family->modelKeys())->unpaid()->withPaid()->with('feeType')->get()
                ->groupBy('student_id')->map(fn ($invoices) => Invoice::inPayingOrder($invoices));

            return view('fees.checkout', [
                'student' => $student,
                'family'  => $family,
                'unpaid'  => $unpaid,
                'nextBookNumbers' => $family->pluck('campus_id')->unique()->mapWithKeys(fn (int $campusId) => [$campusId => $book->next($campusId)]),
                // From the class sheet: the vouchers up to the month that was clicked come ticked.
                'ticked'  => $unpaid->get($student->id, collect())
                    ->filter(fn (Invoice $invoice) => $invoice->month()->format('Y-m') <= (string) $request->string('month'))->pluck('id')->all(),
                // Set only on the page shown right after a payment. One entry for each child's receipt.
                'paid'    => Payment::whereKey(session('receipts', []))->orderBy('id')->get()
                    ->map(fn (Payment $payment) => $payment->onReceipt()->load(['invoice.feeType', 'invoice.student.user', 'bookReceipt'])),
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
