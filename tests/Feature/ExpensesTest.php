<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FeeType;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payslip;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\SchoolTestCase;

class ExpensesTest extends SchoolTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-20 09:00'));
    }

    private function category(string $name = 'Repairs'): int
    {
        return ExpenseCategory::where('institution_id', $this->user('admin')->institution_id)->where('name', $name)->value('id');
    }

    private function write(array $data = [])
    {
        session()->forget('_old_input');

        return $this->submitForm(route('admin.expenses'), route('admin.expenses.store'), $data + [
            'expense_category_id' => $this->category(), 'payee' => 'Karim Electric', 'amount' => 2500, 'spent_on' => '2026-12-18']);
    }

    private function officer(array $permissions, ?int $campusId = null): User
    {
        $role = Role::create(['institution_id' => $this->user('admin')->institution_id, 'name' => 'Officer ' . Role::count(), 'permissions' => $permissions]);

        return User::factory()->create(['institution_id' => $role->institution_id, 'role_id' => $role->id, 'campus_id' => $campusId]);
    }

    private function pay(float $amount, string $date, string $method = 'cash', ?int $campusId = null): void
    {
        $student = Student::first();
        $invoice = Invoice::create(['institution_id' => $student->institution_id, 'campus_id' => $campusId ?? $student->campus_id, 'student_id' => $student->id, 'fee_type_id' => FeeType::first()->id, 'amount' => $amount, 'net_amount' => $amount, 'due_date' => today()]);
        $invoice->payments()->create(['amount' => $amount, 'currency' => 'PKR', 'status' => 'success', 'gateway' => $method, 'paid_at' => $date]);
    }

    private function salaryPaid(User $user, float $net, string $date, string $status = 'paid'): void
    {
        Payslip::create(['institution_id' => $user->institution_id, 'user_id' => $user->id, 'month' => Carbon::parse('2026-11-01'), 'lines' => [], 'days' => [],
            'earnings' => $net, 'deductions' => 0, 'net' => $net, 'status' => $status, 'paid_on' => $status === 'paid' ? Carbon::parse($date) : null]);
    }

    public function test_vouchers_are_numbered_kept_and_cancelled_but_never_changed(): void
    {
        Storage::fake('local');
        $this->signIn('admin');
        $this->write(['bill' => UploadedFile::fake()->image('bill.jpg'), 'method' => 'cheque', 'reference' => '000123'])->assertSessionHas('success', 'Voucher V-00001 saved.');
        $this->write(['amount' => 1000])->assertSessionHas('success', 'Voucher V-00002 saved.');
        $first = Expense::where('number', 1)->sole();

        $this->get(route('admin.expenses'))->assertOk()->assertSee('Rs. 3,500.00');
        $this->get(route('admin.expenses.show', $first))->assertOk()->assertSee('Cheque, 000123')->assertSee('bill.jpg');
        $this->get(route('admin.expenses.bill', $first))->assertOk()->assertDownload('bill.jpg');
        $this->get(route('admin.expenses.bill', Expense::where('number', 2)->sole()))->assertNotFound();

        $this->submitForm(route('admin.expenses.show', $first), route('admin.expenses.cancel', $first), ['cancel_reason' => ''])->assertSessionHasErrors('cancel_reason');
        $this->submitForm(route('admin.expenses.show', $first), route('admin.expenses.cancel', $first), ['cancel_reason' => 'Wrong amount'])->assertSessionHas('success');
        $this->post(route('admin.expenses.cancel', $first), ['cancel_reason' => 'Again'])->assertSessionHas('error');
        $this->assertSame('Wrong amount', $first->fresh()->cancel_reason);
        $this->get(route('admin.expenses'))->assertSee('Rs. 1,000.00')->assertDontSee('Rs. 3,500.00');
        $this->write()->assertSessionHas('success', 'Voucher V-00003 saved.');

        $file = tempnam(sys_get_temp_dir(), 'exp');
        file_put_contents($file, $this->get(route('admin.expenses.download'))->assertOk()->streamedContent());
        $rows = IOFactory::createReader('Xlsx')->load($file)->getActiveSheet()->rangeToArray('A2:J4', null, false, false);
        unlink($file);
        $this->assertSame(['000123', 'Cancelled'], [$rows[0][7], $rows[0][8]]);
        $this->assertEquals([0, 1000, 2500], array_column($rows, 9));
    }

    public function test_bad_vouchers_are_refused_and_saving_twice_writes_one(): void
    {
        $this->signIn('admin');
        $this->write(['spent_on' => '2026-12-21'])->assertSessionHasErrors('spent_on');
        $this->write(['amount' => 0])->assertSessionHasErrors('amount');
        $this->write(['bill' => UploadedFile::fake()->create('virus.php', 5)])->assertSessionHasErrors('bill');
        $other = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $data  = ['form_id' => '7f1f0a52-6f0e-4c39-9b0f-0d5a7a3f1c11', 'expense_category_id' => $this->category(), 'campus_id' => Campus::where('institution_id', $this->user('admin')->institution_id)->value('id'),
            'payee' => 'X', 'amount' => 5, 'spent_on' => '2026-12-01', 'method' => 'cash'];
        $this->post(route('admin.expenses.store'), ['expense_category_id' => $other->expenseCategories()->first()->id] + $data)->assertSessionHasErrors('expense_category_id');
        $this->post(route('admin.expenses.store'), ['campus_id' => $other->campuses()->first()->id] + $data)->assertSessionHasErrors('campus_id');
        $this->assertSame(0, Expense::count());

        $this->post(route('admin.expenses.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.expenses.store'), $data)->assertSessionHas('success', 'This voucher was already saved.');
        $this->assertSame(1, Expense::count());
    }

    public function test_the_report_adds_up_fees_vouchers_and_salaries(): void
    {
        $this->signIn('admin');
        $this->pay(5000, '2026-12-01');
        $this->pay(3000, '2026-12-31 23:30');
        $this->pay(2000, '2026-12-10', 'bank_transfer');
        $this->pay(700, '2026-11-30');
        $this->write(['amount' => 1500]);
        $this->write(['amount' => 400, 'expense_category_id' => $this->category('Rent'), 'spent_on' => '2026-11-05']);
        $this->write(['amount' => 9999]);
        $this->post(route('admin.expenses.cancel', Expense::where('amount', 9999)->sole()), ['cancel_reason' => 'Mistake']);
        $this->salaryPaid($this->user('teacher'), 4000, '2026-12-05');
        $this->salaryPaid($this->user('admin'), 8000, '', 'final');

        $page = $this->get(route('admin.finance'))->assertOk();
        $this->assertEquals(['Cash' => 8000, 'Bank transfer' => 2000], $page->viewData('report')['income']->all());
        $this->assertEquals(['Repairs' => 1500], $page->viewData('report')['expenses']->all());
        $page->assertSeeInOrder(['Rs. 10,000.00', 'Rs. 5,500.00', 'Rs. 4,500.00', 'Salaries paid', 'Rs. 4,000.00']);

        $year = collect($page->viewData('year'))->mapWithKeys(fn ($row) => [$row['month']->format('Y-m') => [$row['in'], $row['out']]]);
        $this->assertCount(12, $year);
        $this->assertEquals([[0, 0], [700, 400], [10000, 5500]], [$year['2026-01'], $year['2026-11'], $year['2026-12']]);
        $this->get(route('admin.finance', ['month' => '2026-11']))->assertOk()->assertSee('Rs. 300.00');
    }

    public function test_each_campus_has_its_own_vouchers_and_report(): void
    {
        $this->signIn('admin');
        $main  = Student::first()->campus_id;
        $other = Campus::create(['institution_id' => $this->user('admin')->institution_id, 'name' => 'Gulshan']);
        $this->write(['campus_id' => $main, 'amount' => 1500])->assertSessionHasNoErrors();
        $this->write(['campus_id' => $other->id, 'amount' => 200, 'payee' => 'Gulshan Plumber'])->assertSessionHasNoErrors();
        $this->pay(5000, '2026-12-01');
        $this->pay(600, '2026-12-01', campusId: $other->id);
        $this->salaryPaid($this->user('teacher'), 4000, '2026-12-05'); // works at every campus
        $this->assertSame([5600.0, 5700.0], $this->totals());
        $this->assertSame([600.0, 200.0], $this->totals(['campus_id' => $other->id]));

        $this->actingAs($this->officer(['expenses.manage', 'finance.view'], $other->id));
        $this->assertSame([600.0, 200.0], $this->totals());
        $this->get(route('admin.finance', ['campus_id' => $main]))->assertSessionHasErrors('campus_id');
        $this->get(route('admin.expenses'))->assertOk()->assertSee('Gulshan Plumber')->assertDontSee('Karim Electric')->assertDontSee('New category');
        $mains = Expense::where('campus_id', $main)->sole();
        $this->get(route('admin.expenses.show', $mains))->assertForbidden();
        $this->get(route('admin.expenses.bill', $mains))->assertForbidden();
        $this->post(route('admin.expenses.cancel', $mains), ['cancel_reason' => 'x'])->assertForbidden();
        $this->post(route('admin.expenses.categories.store'), ['name' => 'X'])->assertForbidden();
    }

    private function totals(array $query = []): array
    {
        $report = $this->get(route('admin.finance', $query))->assertOk()->viewData('report');

        return [$report['totalIn'], $report['totalOut']];
    }

    public function test_categories_and_who_starts_with_access(): void
    {
        $this->signIn('admin');
        $this->submitForm(route('admin.expenses'), route('admin.expenses.categories.store'), ['name' => 'Sports'])->assertSessionHasNoErrors();
        $this->submitForm(route('admin.expenses'), route('admin.expenses.categories.store'), ['name' => 'Sports'])->assertSessionHasErrorsIn('newCategory', 'name');
        $this->submitForm(route('admin.expenses'), route('admin.expenses.categories.update', $this->category('Rent')), ['name' => 'Building rent'])->assertSessionHasNoErrors();
        $this->write(['expense_category_id' => $this->category('Sports')]);
        $this->delete(route('admin.expenses.categories.destroy', $this->category('Sports')))->assertSessionHas('error');
        $this->delete(route('admin.expenses.categories.destroy', $this->category('Transport')))->assertSessionHas('success');

        $other = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $this->assertCount(count(ExpenseCategory::DEFAULTS), $other->expenseCategories);
        $this->delete(route('admin.expenses.categories.destroy', $other->expenseCategories->first()))->assertForbidden();

        foreach (Role::where('name', 'Accountant')->get() as $accountant) {
            $this->assertSame([true, false], [$accountant->grants('expenses.manage'), $accountant->grants('finance.view')]);
        }
    }
}
