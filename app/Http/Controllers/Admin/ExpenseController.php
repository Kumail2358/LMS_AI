<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Institution;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Payment vouchers and their categories. */
class ExpenseController extends Controller
{
    public function index(Request $request)
    {
        $month = $this->month($request);
        $query = $this->vouchers($request, $month);

        return view('expenses.index', [
            'month'      => $month,
            'total'      => (clone $query)->valid()->sum('amount'),
            'expenses'   => $query->with(['category', 'campus'])->latest('spent_on')->latest('number')->paginate(30)->withQueryString(),
            'categories' => ExpenseCategory::where('institution_id', Auth::user()->institution_id)->orderBy('id')->get(),
            'campuses'   => $this->campuses(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'form_id'             => 'required|uuid',
            'expense_category_id' => ['required', $this->existsInInstitution('expense_categories')],
            'campus_id'           => ['required', Rule::in($this->campuses()->modelKeys())],
            'spent_on'            => 'required|date|before_or_equal:today|after_or_equal:' . today()->subYears(2)->toDateString(),
            'payee'               => 'required|string|max:100',
            'description'         => 'nullable|string|max:500',
            'amount'              => 'required|numeric|min:0.01|max:99999999',
            'method'              => ['required', Rule::in(array_keys(Payment::OFFICE_METHODS))],
            'reference'           => 'nullable|string|max:100',
            'bill'                => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        // Pressing Save twice writes one voucher.
        if (!Cache::add("expense:{$data['form_id']}", true, now()->addDay())) {
            return redirect()->route('admin.expenses')->with('success', 'This voucher was already saved.');
        }

        try {
            $expense = $this->write($data, $request->file('bill'));
        } catch (\Throwable $e) {
            // Nothing was saved, so the same form may be sent again.
            Cache::forget("expense:{$data['form_id']}");
            throw $e;
        }

        return redirect()->route('admin.expenses', ['month' => $expense->spent_on->format('Y-m')])->with('success', "Voucher {$expense->voucher_number} saved.");
    }

    public function show(Expense $expense)
    {
        $this->authorizeExpense($expense);

        return view('expenses.voucher', ['expense' => $expense->load(['institution', 'campus', 'category', 'recorder', 'canceller'])]);
    }

    public function bill(Expense $expense)
    {
        $this->authorizeExpense($expense);
        abort_unless($expense->bill_path, 404);

        return Storage::disk('local')->download($expense->bill_path, $expense->bill_name);
    }

    public function cancel(Request $request, Expense $expense)
    {
        $this->authorizeExpense($expense);
        $data = $request->validate(['cancel_reason' => 'required|string|max:255'], ['cancel_reason.required' => 'Say why the voucher is cancelled.']);

        $done = Expense::whereKey($expense->id)->valid()->update(['cancelled_at' => now(), 'cancelled_by' => Auth::id()] + $data);

        return back()->with($done ? 'success' : 'error', $done ? "Voucher {$expense->voucher_number} was cancelled." : 'This voucher was already cancelled.');
    }

    public function download(Request $request)
    {
        $month = $this->month($request);
        $book  = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Expenses');
        $sheet->fromArray(['Voucher', 'Date', 'Category', 'Campus', 'Paid to', 'For', 'Paid by', 'Reference', 'Status', 'Amount']);

        foreach ($this->vouchers($request, $month)->with(['category', 'campus'])->orderBy('number')->get() as $index => $expense) {
            $line = $index + 2;
            foreach ([$expense->voucher_number, $expense->spent_on->toDateString(), $expense->category->name, $expense->campus->name, $expense->payee, $expense->description,
                $expense->method_label, $expense->reference, $expense->cancelled_at ? 'Cancelled' : ''] as $column => $text) {
                // As text, so references keep every digit and nothing can run as a formula.
                $sheet->setCellValueExplicit([$column + 1, $line], (string) $text, DataType::TYPE_STRING);
            }
            // A cancelled voucher counts as nothing when the column is added up.
            $sheet->setCellValue("J{$line}", $expense->cancelled_at ? 0 : $expense->amount);
        }

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), "expenses-{$month->format('Y-m')}.xlsx");
    }

    public function storeCategory(Request $request)
    {
        ExpenseCategory::create($this->validatedCategory($request) + ['institution_id' => Auth::user()->institution_id]);

        return back()->with('success', 'Category added.');
    }

    public function updateCategory(Request $request, ExpenseCategory $category)
    {
        $this->ensureSameInstitution($category->institution_id);
        $category->update($this->validatedCategory($request, $category));

        return back()->with('success', 'Category saved.');
    }

    public function destroyCategory(ExpenseCategory $category)
    {
        $this->ensureSameInstitution($category->institution_id);
        abort_if(Auth::user()->campus_id, 403);
        if ($category->expenses()->exists()) {
            return back()->with('error', "{$category->name} has vouchers, so it cannot be deleted.");
        }
        $category->delete();

        return back()->with('success', 'Category deleted.');
    }

    private function write(array $data, ?UploadedFile $bill): Expense
    {
        $school = Auth::user()->institution_id;
        $file   = $bill ? ['bill_path' => $bill->store("expenses/{$school}", 'local'), 'bill_name' => $bill->getClientOriginalName()] : [];

        return DB::transaction(function () use ($data, $school, $file) {
            // Locked so two people saving at once get different numbers.
            Institution::whereKey($school)->lockForUpdate()->first();

            return Expense::create(collect($data)->except(['form_id', 'bill'])->all() + $file + [
                'institution_id' => $school,
                'number'         => Expense::where('institution_id', $school)->max('number') + 1,
                'recorded_by'    => Auth::id(),
            ]);
        });
    }

    private function validatedCategory(Request $request, ?ExpenseCategory $category = null): array
    {
        // Categories are for the whole school, so they are not for someone who sees one campus.
        abort_if(Auth::user()->campus_id, 403);

        return $request->validateWithBag($category ? "category{$category->id}" : 'newCategory', [
            'name' => ['required', 'string', 'max:50', Rule::unique('expense_categories')->where('institution_id', Auth::user()->institution_id)->ignore($category)],
        ]);
    }

    private function vouchers(Request $request, Carbon $month): Builder
    {
        return Expense::forStaff(Auth::user())
            ->whereDate('spent_on', '>=', $month)->whereDate('spent_on', '<=', $month->copy()->endOfMonth())
            ->when($request->query('category'), fn ($q, $id) => $q->where('expense_category_id', $id));
    }

    private function month(Request $request): Carbon
    {
        $request->validate(['month' => 'nullable|date_format:Y-m', 'category' => 'nullable|integer']);

        return Carbon::createFromFormat('!Y-m', $request->query('month') ?? today()->format('Y-m'));
    }

    private function authorizeExpense(Expense $expense): void
    {
        abort_unless($expense->isInScopeOf(Auth::user()), 403);
    }
}
