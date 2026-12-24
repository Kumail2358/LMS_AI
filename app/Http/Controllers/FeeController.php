<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FeeController extends Controller
{
    // ── Student/Parent View ────────────────────────────────────────────────────

    public function index(?Student $student = null)
    {
        $user = Auth::user();

        // Resolve student context
        $student ??= match ($user->role?->slug) {
            'student' => $user->student,
            'parent'  => $user->guardian?->students()->first(),
            default   => null,
        };

        if (!$student) {
            return redirect()->route($user->can('fees.view') ? 'admin.fees' : 'dashboard');
        }

        $this->authorizeStudentAccess($student);

        $invoices = $student->invoices()
            ->with(['feeType', 'academicYear', 'payments'])
            ->orderBy('due_date')
            ->get();

        // Lets a parent switch between their children.
        $siblings = $user->isParent() ? $user->guardian->students()->with('user')->get() : collect();

        return view('fees.index', compact('student', 'invoices', 'siblings'));
    }

    public function showInvoice(Invoice $invoice)
    {
        $this->authorizeInvoiceAccess($invoice);
        $invoice->load(['feeType', 'student.user', 'student.gradeLevel', 'payments', 'academicYear', 'semester']);

        return view('fees.invoice', compact('invoice'));
    }

    // ── Payment ────────────────────────────────────────────────────────────────

    /**
     * Record money the school office has received. Needs fees.manage: parents and students
     * must never be able to mark their own invoice as paid.
     */
    public function recordPayment(Request $request, Invoice $invoice)
    {
        $this->authorizeInvoiceAccess($invoice);

        $data = $request->validate([
            'amount'         => 'required|numeric|min:0.01',
            'method'         => ['required', Rule::in(array_keys(Payment::OFFICE_METHODS))],
            'transaction_id' => 'nullable|string|max:100|unique:payments,transaction_id',
            'paid_at'        => 'required|date|before_or_equal:today',
        ]);

        DB::transaction(function () use ($invoice, $data) {
            // Lock the invoice so two cashiers cannot record the same balance twice.
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            $due     = $invoice->amountDue();

            if (!in_array($invoice->status, Invoice::UNPAID, true) || $data['amount'] > $due) {
                throw ValidationException::withMessages([
                    'amount' => 'The amount is more than the outstanding balance of ' . $invoice->institution->formatMoney($due) . '.',
                ]);
            }

            $invoice->payments()->create([
                'processed_by'   => Auth::id(),
                'transaction_id' => $data['transaction_id'] ?? 'TXN-' . Str::ulid(),
                'amount'         => $data['amount'],
                'currency'       => $invoice->institution->currency,
                'status'         => 'success',
                'gateway'        => $data['method'],
                'paid_at'        => $data['paid_at'],
            ]);

            $invoice->update(['status' => $invoice->amountDue() <= 0 ? 'paid' : 'partial']);
        });

        return back()->with('success', 'Payment of ' . $invoice->institution->formatMoney($data['amount']) . ' recorded.');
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
        $user     = Auth::user();
        $feeTypes = FeeType::where('institution_id', $user->institution_id)->get();
        $campuses = $this->campuses();
        $inScope  = fn ($q) => $q->forStaff($user)
            ->when($request->query('campus_id'), fn ($q, $id) => $q->where('campus_id', $id));

        $invoices = Invoice::where($inScope)
            ->with(['student.user', 'feeType', 'payments'])
            ->when($request->query('status'), fn ($q, $status) => match ($status) {
                'overdue' => $q->overdue(),
                default   => $q->where('status', $status),
            })
            ->when($request->query('fee_type_id'), fn ($q, $id) => $q->where('fee_type_id', $id))
            ->when($request->query('search'), fn ($q, $search) => $q->where(fn ($q) => $q
                ->where('invoice_number', 'like', "%{$search}%")
                ->orWhereHas('student', fn ($q) => $q
                    ->where('student_id', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($q) => $q->where('name', 'like', "%{$search}%")))))
            ->latest()
            ->paginate(25);

        $billed    = Invoice::where($inScope)->where('status', '!=', 'waived')->sum('net_amount');
        $collected = Payment::where('status', 'success')
            ->whereHas('invoice', fn ($q) => $q->where($inScope)->where('status', '!=', 'waived'))
            ->sum('amount');

        $summary = [
            'total_invoiced'    => $billed,
            'total_collected'   => $collected,
            'total_outstanding' => $billed - $collected,
            'overdue_count'     => Invoice::where($inScope)->overdue()->count(),
        ];

        return view('fees.admin', compact('invoices', 'feeTypes', 'summary', 'campuses'));
    }

    public function createInvoiceForm()
    {
        $institutionId = Auth::user()->institution_id;

        return view('fees.create', [
            'feeTypes'      => FeeType::where('institution_id', $institutionId)->orderBy('name')->get(),
            'academicYears' => AcademicYear::where('institution_id', $institutionId)->orderByDesc('start_date')->get(),
            'gradeLevels'   => GradeLevel::where('institution_id', $institutionId)->orderBy('order')->get(),
            'students'      => Student::forStaff(Auth::user())
                ->where('status', 'active')
                ->with(['user', 'gradeLevel'])
                ->get()
                ->sortBy('user.name'),
        ]);
    }

    public function createInvoice(Request $request)
    {
        $data = $request->validate([
            'student_ids'      => 'required|array',
            'student_ids.*'    => ['distinct', $this->existsInScope('students')],
            'fee_type_id'      => ['required', $this->existsInInstitution('fee_types')],
            'amount'           => 'required|numeric|min:0.01',
            'discount'         => 'nullable|numeric|min:0|lt:amount',
            'fine'             => 'nullable|numeric|min:0',
            'due_date'         => 'required|date',
            'academic_year_id' => ['nullable', $this->existsInInstitution('academic_years')],
            'notes'            => 'nullable|string|max:1000',
        ], [
            'student_ids.required' => 'Choose at least one student.',
        ]);

        $discount = $data['discount'] ?? 0;
        $fine     = $data['fine'] ?? 0;

        DB::transaction(function () use ($data, $discount, $fine) {
            foreach ($data['student_ids'] as $studentId) {
                Invoice::create([
                    'institution_id'   => Auth::user()->institution_id,
                    'student_id'       => $studentId,
                    'fee_type_id'      => $data['fee_type_id'],
                    'academic_year_id' => $data['academic_year_id'] ?? null,
                    'amount'           => $data['amount'],
                    'discount'         => $discount,
                    'fine'             => $fine,
                    'net_amount'       => $data['amount'] - $discount + $fine,
                    'due_date'         => $data['due_date'],
                    'notes'            => $data['notes'] ?? null,
                ]);
            }
        });

        return redirect()->route('admin.fees')->with('success', count($data['student_ids']) . ' invoice(s) created.');
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function authorizeStudentAccess(Student $student): void
    {
        $user = Auth::user();

        $allowed = match ($user->role?->slug) {
            'student' => $user->student?->id === $student->id,
            'parent'  => (bool) $user->guardian?->students()->whereKey($student->id)->exists(),
            default   => $user->can('fees.view') && $student->isInScopeOf($user),
        };

        abort_unless($allowed, 403);
    }

    /** Office staff reach an invoice through its campus, or through the student's if they have moved. */
    private function authorizeInvoiceAccess(Invoice $invoice): void
    {
        if (Auth::user()->can('fees.view') && $invoice->isInScopeOf(Auth::user())) {
            return;
        }

        $this->authorizeStudentAccess($invoice->student);
    }
}
