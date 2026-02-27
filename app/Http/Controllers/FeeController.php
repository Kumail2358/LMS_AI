<?php

namespace App\Http\Controllers;

use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FeeController extends Controller
{
    // ── Student/Parent View ────────────────────────────────────────────────────

    public function index(Student $student = null)
    {
        $user = Auth::user();

        // Resolve student context
        if ($student === null) {
            $student = match ($user->role?->slug) {
                'student' => $user->student,
                'parent'  => $user->guardian?->students()->first(),
                default   => null,
            };
        }

        if (!$student) return redirect()->route('dashboard');

        // For parent, verify ownership
        if ($user->isParent()) {
            $ownedStudentIds = $user->guardian->students()->pluck('students.id');
            abort_unless($ownedStudentIds->contains($student->id), 403);
        }

        $pendingInvoices = $student->invoices()
            ->whereIn('status',['pending','overdue'])
            ->with('feeType')
            ->orderBy('due_date')
            ->get();

        $paidInvoices = $student->invoices()
            ->where('status','paid')
            ->with(['feeType','payments.paymentMethod'])
            ->latest()
            ->get();

        $totalOutstanding = $pendingInvoices->sum('net_amount');
        $totalPaidThisYear = Payment::whereHas('invoice', fn($q) => $q->where('student_id', $student->id))
            ->where('status','success')
            ->whereYear('paid_at', now()->year)
            ->sum('amount');

        $nextDue = $pendingInvoices->sortBy('due_date')->first();

        $paymentMethods = PaymentMethod::where('user_id', $user->id)->get();

        return view('fees.index', compact(
            'student','pendingInvoices','paidInvoices',
            'totalOutstanding','totalPaidThisYear','nextDue','paymentMethods'
        ));
    }

    public function showInvoice(Invoice $invoice)
    {
        $this->authorizeInvoiceAccess($invoice);
        $invoice->load(['feeType','student.user','payments.paymentMethod','academicYear','semester']);
        return view('fees.invoice', compact('invoice'));
    }

    // ── Payment ────────────────────────────────────────────────────────────────

    public function pay(Request $request, Invoice $invoice)
    {
        $this->authorizeInvoiceAccess($invoice);

        $data = $request->validate([
            'payment_method_id' => 'nullable|exists:payment_methods,id',
            'amount'            => "required|numeric|min:1|max:{$invoice->amountDue()}",
        ]);

        $amountDue = $invoice->amountDue();
        if ($data['amount'] > $amountDue) {
            return back()->withErrors(['amount' => "Payment exceeds outstanding balance of \${$amountDue}"]);
        }

        DB::transaction(function () use ($invoice, $data) {
            Payment::create([
                'invoice_id'        => $invoice->id,
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'amount'            => $data['amount'],
                'currency'          => $invoice->institution->currency,
                'status'            => 'success', // In real app, integrate with payment gateway
                'gateway'           => 'manual',
                'paid_at'           => now(),
                'transaction_id'    => 'TXN-' . strtoupper(uniqid()),
            ]);

            // Update invoice status
            $newAmountDue = $invoice->fresh()->amountDue();
            $status = $newAmountDue <= 0 ? 'paid' : 'partial';
            $invoice->update(['status' => $status]);
        });

        return back()->with('success', 'Payment of $' . number_format($data['amount'], 2) . ' processed successfully.');
    }

    // ── Payment Methods ────────────────────────────────────────────────────────

    public function addPaymentMethod(Request $request)
    {
        $data = $request->validate([
            'type'     => 'required|in:card,bank,mobile_wallet',
            'label'    => 'required|string|max:100',
            'provider' => 'nullable|string|max:50',
            'last4'    => 'nullable|string|size:4',
            'expiry'   => 'nullable|string|max:7',
        ]);

        $data['user_id'] = Auth::id();

        // If first method, make it default
        if (!PaymentMethod::where('user_id', Auth::id())->exists()) {
            $data['is_default'] = true;
        }

        PaymentMethod::create($data);

        return back()->with('success', 'Payment method added.');
    }

    public function deletePaymentMethod(PaymentMethod $method)
    {
        abort_unless($method->user_id === Auth::id(), 403);
        $method->delete();
        return back()->with('success', 'Payment method removed.');
    }

    // ── Admin Fee Management ───────────────────────────────────────────────────

    public function adminIndex(Request $request)
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        $institution = Auth::user()->institution;
        $feeTypes    = FeeType::where('institution_id', $institution->id)->get();

        $invoices = Invoice::where('institution_id', $institution->id)
            ->with(['student.user','feeType'])
            ->when($request->status, fn($q, $status) => $q->where('status', $status))
            ->when($request->fee_type_id, fn($q, $ft) => $q->where('fee_type_id', $ft))
            ->latest()
            ->paginate(25);

        $summary = [
            'total_billed'  => Invoice::where('institution_id', $institution->id)->sum('net_amount'),
            'total_paid'    => Payment::whereHas('invoice', fn($q) => $q->where('institution_id', $institution->id))->where('status','success')->sum('amount'),
            'total_pending' => Invoice::where('institution_id', $institution->id)->where('status','pending')->sum('net_amount'),
            'total_overdue' => Invoice::where('institution_id', $institution->id)->where('status','overdue')->sum('net_amount'),
        ];

        return view('fees.admin', compact('invoices','feeTypes','summary'));
    }

    public function createInvoice(Request $request)
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        $data = $request->validate([
            'student_ids'    => 'required|array',
            'student_ids.*'  => 'exists:students,id',
            'fee_type_id'    => 'required|exists:fee_types,id',
            'amount'         => 'required|numeric|min:0',
            'discount'       => 'nullable|numeric|min:0',
            'fine'           => 'nullable|numeric|min:0',
            'due_date'       => 'required|date',
            'academic_year_id'=> 'nullable|exists:academic_years,id',
            'semester_id'    => 'nullable|exists:semesters,id',
            'notes'          => 'nullable|string',
        ]);

        $discount = $data['discount'] ?? 0;
        $fine     = $data['fine'] ?? 0;

        foreach ($data['student_ids'] as $studentId) {
            Invoice::create([
                'institution_id'   => Auth::user()->institution_id,
                'student_id'       => $studentId,
                'fee_type_id'      => $data['fee_type_id'],
                'academic_year_id' => $data['academic_year_id'] ?? null,
                'semester_id'      => $data['semester_id'] ?? null,
                'amount'           => $data['amount'],
                'discount'         => $discount,
                'fine'             => $fine,
                'net_amount'       => $data['amount'] - $discount + $fine,
                'due_date'         => $data['due_date'],
                'notes'            => $data['notes'] ?? null,
            ]);
        }

        return back()->with('success', count($data['student_ids']) . ' invoice(s) created.');
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function authorizeInvoiceAccess(Invoice $invoice): void
    {
        $user = Auth::user();

        if ($user->isStudent()) {
            abort_unless($user->student?->id === $invoice->student_id, 403);
        } elseif ($user->isParent()) {
            $studentIds = $user->guardian->students()->pluck('students.id');
            abort_unless($studentIds->contains($invoice->student_id), 403);
        } elseif (!$user->isAdmin()) {
            abort(403);
        }
    }
}
