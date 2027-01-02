<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\BookReceipt;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Scholarship;
use App\Models\Student;
use App\Services\ChallanRun;
use App\Services\GroupPayment;
use App\Services\ReceiptBook;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
            ->with(['feeType', 'academicYear', 'payments.bookReceipt'])
            ->orderBy('due_date')
            ->get();

        // Newest month first, and each month's payments in the order they came in.
        $months = $invoices->sortBy(fn (Invoice $invoice) => $invoice->month()->format('Y-m-d'))
            ->groupBy(fn (Invoice $invoice) => $invoice->month()->format('Y-m'))
            ->reverse();

        // Lets a parent switch between their children.
        $siblings = $user->isParent() ? $user->guardian->students()->with('user')->get() : collect();

        // Only the office sets discounts and optional fees.
        $optionalFees = $user->can('fees.manage')
            ? FeeType::where('institution_id', $student->institution_id)->where('is_mandatory', false)->orderBy('name')->get()
            : collect();
        $unpaid = $user->can('fees.manage')
            ? Invoice::inPayingOrder($invoices->whereIn('status', Invoice::UNPAID))
            : collect();

        $scholarships = $student->scholarships()->orderBy('name')->get();
        $availableScholarships = $user->can('fees.manage')
            ? Scholarship::where('institution_id', $student->institution_id)->where('is_active', true)->orderBy('name')->get()
            : collect();

        $preview = $user->can('fees.manage') && $student->status === 'active' ? app(ChallanRun::class)->preview($student, today()) : null;

        return view('fees.index', compact('preview', 'student', 'invoices', 'months', 'siblings', 'optionalFees', 'unpaid', 'scholarships', 'availableScholarships')
            + ['nextBookNumber' => app(ReceiptBook::class)->next($student->campus_id)]);
    }

    public function showInvoice(Invoice $invoice)
    {
        $this->authorizeInvoiceAccess($invoice);
        $invoice->load(['feeType', 'items', 'institution', 'student.user', 'student.gradeLevel', 'payments.bookReceipt', 'academicYear', 'semester']);

        return view('fees.invoice', ['invoice' => $invoice, 'nextBookNumber' => app(ReceiptBook::class)->next($invoice->campus_id)]);
    }

    /** The printable challan, with a copy each for the bank, the school and the parent. */
    public function printInvoice(Invoice $invoice)
    {
        $this->authorizeInvoiceAccess($invoice);

        return view('fees.challan-print', Invoice::printData(new Collection([$invoice])));
    }

    public function receipt(Payment $payment)
    {
        $this->authorizeInvoiceAccess($payment->invoice);
        abort_unless($payment->status === 'success', 404);

        return view('fees.receipt', ['receipts' => collect([$this->onReceipt($payment)])]);
    }

    /** The receipts of several children on one print, a page each. Needs fees.manage. */
    public function receipts(Request $request)
    {
        $ids      = $request->validate(['payments' => 'required|array|max:20', 'payments.*' => 'integer'])['payments'];
        $payments = Payment::whereKey($ids)->where('status', 'success')->with('invoice.student')->orderBy('id')->get();
        abort_if($payments->isEmpty(), 404);
        $payments->each(fn (Payment $payment) => $this->authorizeInvoiceAccess($payment->invoice));

        return view('fees.receipt', ['receipts' => $payments->map(fn (Payment $payment) => $this->onReceipt($payment))]);
    }

    private function onReceipt(Payment $payment): Collection
    {
        return $payment->onReceipt()->load(['invoice.institution', 'invoice.campus', 'invoice.feeType', 'invoice.payments', 'invoice.student.user', 'invoice.student.gradeLevel', 'processedBy', 'bookReceipt']);
    }

    /** Delete a bill made by mistake. Once money has been received it has to stay. */
    public function destroyInvoice(Invoice $invoice)
    {
        $this->authorizeInvoiceAccess($invoice);

        $deleted = DB::transaction(function () use ($invoice) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->first();

            return $invoice && !$invoice->payments()->exists() && $invoice->delete();
        });

        return $deleted
            ? redirect()->route('admin.fees')->with('success', "Invoice {$invoice->invoice_number} deleted.")
            : back()->withErrors(['invoice' => 'This invoice has a payment, so it cannot be deleted.']);
    }

    public function waiveLateFine(Invoice $invoice)
    {
        $this->authorizeInvoiceAccess($invoice);

        DB::transaction(function () use ($invoice) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            $before  = (float) $invoice->amount - (float) $invoice->discount + (float) $invoice->fine;
            // Late fine that was already paid is not given back.
            $fine    = max(0, round($invoice->amountPaid() - $before, 2));

            $invoice->fill(['late_fine' => $fine, 'late_fine_waived' => true, 'net_amount' => $before + $fine]);
            if ($invoice->amountDue() <= 0) {
                $invoice->status = 'paid';
            }
            $invoice->save();
        });

        return back()->with('success', 'Late fine removed.');
    }

    // ── Payment ────────────────────────────────────────────────────────────────

    /**
     * Record money the school office has received. Needs fees.manage: parents and students
     * must never be able to mark their own invoice as paid.
     */
    public function recordPayment(Request $request, Invoice $invoice, ReceiptBook $book)
    {
        $this->authorizeInvoiceAccess($invoice);

        $data = $request->validate([
            'amount'         => 'required|numeric|min:0.01',
            'method'         => ['required', Rule::in(array_keys(Payment::OFFICE_METHODS))],
            'transaction_id' => 'nullable|string|max:100|unique:payments,transaction_id',
            'paid_at'        => 'required|date|before_or_equal:today',
            'book_number'    => BookReceipt::RULES,
        ]);

        DB::transaction(function () use ($invoice, $data, $book) {
            // Lock the invoice so two cashiers cannot record the same balance twice.
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->first();
            // The fine is judged by the day the money came in, not the day it is typed in.
            $invoice->updateLateFine(Carbon::parse($data['paid_at']));
            $due     = $invoice->amountDue();

            if (!in_array($invoice->status, Invoice::UNPAID, true) || $data['amount'] > $due) {
                throw ValidationException::withMessages([
                    'amount' => 'The amount is more than the outstanding balance of ' . $invoice->institution->formatMoney($due) . '.',
                ]);
            }

            $payment = $invoice->payments()->create([
                'processed_by'   => Auth::id(),
                'transaction_id' => $data['transaction_id'] ?? 'TXN-' . Str::ulid(),
                'amount'         => $data['amount'],
                'currency'       => $invoice->institution->currency,
                'status'         => 'success',
                'gateway'        => $data['method'],
                'paid_at'        => $data['paid_at'],
            ]);

            if (isset($data['book_number'])) {
                $book->assign(collect([$payment]), $invoice->campus_id, (int) $data['book_number'], 'book_number');
            }

            $invoice->update(['status' => $invoice->amountDue() <= 0 ? 'paid' : 'partial']);
        });

        return back()->with('success', 'Payment of ' . $invoice->institution->formatMoney($data['amount']) . ' recorded.');
    }

    /** One amount for several unpaid bills of a student, and of their brothers and sisters. Needs fees.manage, like recordPayment. */
    public function recordGroupPayment(Request $request, Student $student, GroupPayment $payment)
    {
        $this->ensureInScope($student);

        $data = $request->validate([
            'invoice_ids'    => 'required|array',
            'invoice_ids.*'  => 'integer|distinct',
            'amount'         => 'required|numeric|decimal:0,2|min:0.01',
            'method'         => ['required', Rule::in(array_keys(Payment::OFFICE_METHODS))],
            'transaction_id' => 'nullable|string|max:100|unique:payments,transaction_id',
            'paid_at'        => 'required|date|before_or_equal:today',
            // The paper receipts written for this payment, by student.
            'book_numbers'   => 'nullable|array',
            'book_numbers.*' => [...BookReceipt::RULES, 'distinct'],
            // The notes handed over at the checkout, only to work out the change.
            'tendered'       => 'exclude_unless:method,cash|nullable|numeric|decimal:0,2|gte:amount',
        ], [
            'invoice_ids.required' => 'Tick at least one voucher.',
            'book_numbers.*.distinct' => 'Each child needs a receipt number of their own.',
            'tendered.gte'         => 'The cash given is less than the amount to pay now.',
        ]);

        $ids      = array_map('intval', $data['invoice_ids']);
        $books    = array_map(fn ($number) => $number === null ? null : (int) $number, $data['book_numbers'] ?? []);
        $details  = [(float) $data['amount'], $data['method'], $data['transaction_id'] ?? null, Carbon::parse($data['paid_at']), Auth::user()];
        // Bills of the other children in the family, by child. Any other bill is left for the check in GroupPayment to refuse.
        $children = $student->siblings()->forStaff(Auth::user())->with('institution')->get()
            ->map(fn (Student $child) => ['student' => $child, 'invoice_ids' => $child->invoices()->whereKey($ids)->pluck('id')->all(), 'book_number' => $books[$child->id] ?? null])
            ->filter(fn (array $child) => $child['invoice_ids'])->values();
        $own      = array_values(array_diff($ids, $children->pluck('invoice_ids')->flatten()->all()));

        if ($children->isEmpty()) {
            $receipts = collect([$payment->record($student, $ids, ...$details, bookNumber: $books[$student->id] ?? null)]);
        } elseif (!$own && $children->count() === 1) {
            $receipts = collect([$payment->record($children[0]['student'], $ids, ...$details, bookNumber: $children[0]['book_number'])]);
        } else {
            $receipts = $payment->recordFamily($own ? $children->push(['student' => $student, 'invoice_ids' => $own, 'book_number' => $books[$student->id] ?? null]) : $children, ...$details);
        }
        $unpaid   = Invoice::whereKey($data['invoice_ids'])->unpaid()->count();

        return back()
            ->with('success', 'Payment of ' . $student->institution->formatMoney($data['amount']) . ' recorded.'
                . ($unpaid ? " It did not cover {$unpaid} of the chosen voucher(s) in full." : ''))
            ->with('receipt', $receipts->first()->first()->id)
            ->with('receipts', $receipts->map(fn ($payments) => $payments->first()->id)->all())
            ->with('change', isset($data['tendered']) ? round($data['tendered'] - $data['amount'], 2) : null);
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
            ->withPaid()
            ->with(['student.user', 'feeType'])
            ->when($request->query('status'), fn ($q, $status) => match ($status) {
                'overdue' => $q->overdue(),
                default   => $q->where('status', $status),
            })
            ->when($request->query('fee_type_id'), fn ($q, $id) => $q->where(fn ($q) => $q
                ->where('fee_type_id', $id)->orWhereHas('items', fn ($q) => $q->where('fee_type_id', $id))))
            ->when($request->query('search'), fn ($q, $search) => $q->where(fn ($q) => $q
                ->where('invoice_number', 'like', "%{$search}%")
                ->when(ctype_digit($search), fn ($q) => $q->orWhereHas('payments.bookReceipt', fn ($q) => $q->where('number', $search)))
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
            'use_discounts'    => 'boolean',
        ], [
            'student_ids.required' => 'Choose at least one student.',
        ]);

        $discount = $data['discount'] ?? 0;
        $fine     = $data['fine'] ?? 0;

        $due      = Carbon::parse($data['due_date']);
        $fees     = [['id' => (int) $data['fee_type_id'], 'tuition' => FeeType::find($data['fee_type_id'])->is_tuition, 'amount' => $data['amount']]];
        $students = Student::whereKey($data['student_ids'])
            ->with(['scholarships', 'invoices' => fn ($q) => $q->whereNotNull('discount_lines')])->get()->keyBy('id');

        DB::transaction(function () use ($request, $data, $discount, $fine, $due, $fees, $students) {
            foreach ($data['student_ids'] as $studentId) {
                $student = $students[$studentId];
                // An empty list remembers that the office wanted no discounts here.
                $lines   = $request->boolean('use_discounts') ? $student->discountsOn($fees, $due,
                    Invoice::takenBy($student->invoices->filter(fn (Invoice $other) => $other->month()->isSameMonth($due))), (float) $discount) : [];
                $off     = $lines ? round(array_sum(array_column($lines, 'amount')), 2) : $discount;
                $net     = round($data['amount'] - $off + $fine, 2);
                Invoice::create([
                    'institution_id'   => Auth::user()->institution_id,
                    'student_id'       => $studentId,
                    'fee_type_id'      => $data['fee_type_id'],
                    'academic_year_id' => $data['academic_year_id'] ?? null,
                    'amount'           => $data['amount'],
                    'discount'         => $off,
                    'discount_lines'   => $request->boolean('use_discounts') ? ($lines ?: null) : [],
                    'fine'             => $fine,
                    'net_amount'       => $net,
                    'status'           => $net > 0 ? 'pending' : 'paid',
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
