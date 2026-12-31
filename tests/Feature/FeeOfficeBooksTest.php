<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\BookReceipt;
use App\Models\Campus;
use App\Models\ClassFee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Services\ReceiptBook;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\SchoolTestCase;

/** The office's own books: the paper receipt numbers, the day book, the July to June summary and the class summary. */
class FeeOfficeBooksTest extends SchoolTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00');
    }

    private function child(array $data = [], ?string $gender = null): Student
    {
        $first = Student::first();
        $user  = User::factory()->create(['institution_id' => $first->institution_id, 'role_id' => $first->user->role_id, 'gender' => $gender]);

        return Student::create($data + ['user_id' => $user->id, 'institution_id' => $first->institution_id, 'campus_id' => $first->campus_id,
            'grade_level_id' => $first->grade_level_id, 'student_id' => "S-{$user->id}"]);
    }

    private function bill(Student $student, string $month, array $data = []): Invoice
    {
        return Invoice::create($data + ['institution_id' => $student->institution_id, 'student_id' => $student->id, 'billing_month' => "{$month}-01",
            'amount' => 1000, 'net_amount' => 1000, 'due_date' => "{$month}-10"]);
    }

    /** A challan of 1,100 tuition, 300 annual charges and 200 computer fee, with half fee: 1,050 to pay. */
    private function halfFeeBill(Student $student, string $month, array $data = []): Invoice
    {
        $bill = $this->bill($student, $month, $data + ['amount' => 1600, 'discount' => 550, 'net_amount' => 1050,
            'discount_lines' => [['name' => 'Half fee', 'amount' => 550, 'tuition' => true]]]);
        foreach (['Tuition Fee' => 1100, 'Annual Charges' => 300, 'Computer Fee' => 200] as $name => $amount) {
            $type = FeeType::firstOrCreate(['institution_id' => $student->institution_id, 'name' => $name], ['frequency' => 'monthly', 'is_mandatory' => true]);
            $bill->items()->create(['fee_type_id' => $type->id, 'name' => $name, 'amount' => $amount]);
        }

        return $bill;
    }

    private function received(Invoice $bill, float $amount, string $day, array $data = []): Payment
    {
        return $bill->payments()->create($data + ['amount' => $amount, 'status' => 'success', 'gateway' => 'cash', 'paid_at' => $day, 'transaction_id' => uniqid('T-')]);
    }

    private function checkout(array $bills, array $input)
    {
        $page = route('admin.fee-checkout', ['student' => Student::first()->id]);
        // Opened once before, because right after a payment the page shows the receipt.
        $this->get($page);

        return $this->submitForm($page, route('admin.fees.group-payment.store', Student::first()),
            ['invoice_ids' => collect($bills)->pluck('id')->all()] + $input);
    }

    public function test_paper_receipt_numbers_follow_the_book(): void
    {
        $this->signIn('admin');
        $first  = Student::first();
        $second = $this->child();
        $second->guardians()->attach($first->guardians->first());
        [$a, $b, $c, $d, $e] = [$this->bill($first, '2026-04'), $this->bill($first, '2026-05'), $this->bill($second, '2026-04'), $this->bill($first, '2026-06'), $this->bill($second, '2026-05')];
        $book = fn (Student $student) => "book_numbers[{$student->id}]";

        // Two children, two paper receipts. The same number for both is refused.
        $this->checkout([$a, $b, $c], ['amount' => 3000, $book($first) => 46837, $book($second) => 46837])->assertSessionHasErrors("book_numbers.{$first->id}");
        $this->checkout([$a, $b, $c], ['amount' => 3000, $book($first) => 46837, $book($second) => 46838])->assertSessionHasNoErrors();
        $this->assertSame([46837, 46837, 46838], Payment::orderBy('invoice_id')->get()->map(fn ($payment) => $payment->bookReceipt->number)->all());

        // The next number comes filled in. A used one is refused, and no money is recorded.
        $this->assertSame(46839, app(ReceiptBook::class)->next($first->campus_id));
        $this->checkout([$d], ['amount' => 1000, $book($first) => 46838])->assertSessionHasErrors(["book_numbers.{$first->id}" => 'Book receipt 46838 is already used. The next free number is 46839.']);
        $this->assertSame(3, Payment::count());
        $this->submitForm(route('fees.invoice', $d), route('admin.fees.payment.store', $d))->assertSessionHasNoErrors();
        $payment = $d->payments()->sole();
        $this->assertSame(46839, $payment->bookReceipt->number);

        // A mistyped number is corrected for the whole receipt, and does not move the suggestion.
        $change = route('admin.fees.book-number', $payment);
        $this->submitForm(route('fees.invoice', $d), $change, ['book_number' => 46837])->assertSessionHasErrors('book_number');
        $this->submitForm(route('fees.invoice', $a), route('admin.fees.book-number', $a->payments()->sole()), ['book_number' => 46800])->assertSessionHasNoErrors();
        $this->assertSame(46800, $b->payments()->sole()->bookReceipt->number);
        $this->assertSame(46840, app(ReceiptBook::class)->next($first->campus_id));

        // It shows wherever the office looks for it.
        $this->get(route('fees.receipt', $a->payments()->sole()))->assertSeeInOrder(['Book receipt no', '46800']);
        $this->get(route('admin.fees.sheet', ['class' => "g{$first->grade_level_id}"]))->assertSee('46800')->assertDontSee($a->payments()->sole()->receipt_number);
        $this->get(route('admin.fee-checkout', ['search' => '46838']))->assertSee($second->student_id)->assertDontSee($first->student_id);
        $this->get(route('admin.fees', ['search' => '46838']))->assertSee($c->invoice_number)->assertDontSee($a->invoice_number);

        // It can be left out, or taken off again.
        $this->submitForm(route('fees.invoice', $e), route('admin.fees.payment.store', $e), ['book_number' => ''])->assertSessionHasNoErrors();
        $this->assertNull($e->payments()->sole()->book_receipt_id);
        $this->submitForm(route('fees.invoice', $d), $change, ['book_number' => ''])->assertSessionHasNoErrors();
        $this->assertNull($payment->fresh()->book_receipt_id);
        $this->assertSame(2, BookReceipt::count());
    }

    public function test_each_campus_has_its_own_book_and_only_the_fee_office_changes_it(): void
    {
        $admin   = $this->signIn('admin');
        $student = Student::first();
        $payment = $this->received($this->bill($student, '2026-04'), 1000, '2026-12-01');
        $campus  = Campus::create(['institution_id' => $admin->institution_id, 'name' => 'Gulshan']);
        BookReceipt::create(['campus_id' => $campus->id, 'number' => 5]);
        $change  = route('admin.fees.book-number', $payment);
        $this->put($change, ['book_number' => 5])->assertSessionHasNoErrors();
        $this->assertSame(5, $payment->fresh()->bookReceipt->number);

        $online = $this->received($this->bill($student, '2026-05'), 1000, '2026-12-01', ['gateway' => '1bill']);
        $this->put(route('admin.fees.book-number', $online), ['book_number' => 6])->assertNotFound();
        $admin->update(['campus_id' => $campus->id]);
        $this->put($change, ['book_number' => 7])->assertForbidden();
        foreach (['parent', 'teacher'] as $role) {
            $this->signIn($role);
            $this->put($change, ['book_number' => 7])->assertForbidden();
        }
        $this->assertSame(5, $payment->fresh()->bookReceipt->number);
    }

    public function test_a_payment_is_divided_over_the_fees_of_its_bill(): void
    {
        $student = Student::first();
        $bill    = $this->halfFeeBill($student, '2026-04');
        $this->assertSame(['Tuition Fee' => 550.0, 'Annual Charges' => 300.0, 'Computer Fee' => 200.0], array_map('floatval', $bill->fresh()->netByFee()));

        // Two parts fill the fees in order. A fine that comes later does not change the first part.
        [$one, $two] = [$this->received($bill, 600, '2026-12-01'), $this->received($bill, 450, '2026-12-02')];
        $this->assertEquals(['Tuition Fee' => 550, 'Annual Charges' => 50], $bill->fresh()->shareOut($one));
        $bill->update(['late_fine' => 100, 'net_amount' => 1150]);
        $three = $this->received($bill, 100, '2026-12-03');
        $this->assertEquals(['Tuition Fee' => 550, 'Annual Charges' => 50], $bill->fresh()->shareOut($one));
        $this->assertEquals(['Annual Charges' => 250, 'Computer Fee' => 200], $bill->fresh()->shareOut($two));
        $this->assertEquals(['Fines' => 100], $bill->fresh()->shareOut($three));

        // A discount on everything comes off every fee, and no paisa is lost.
        $odd = $this->halfFeeBill($student, '2026-05', ['discount' => 650.01, 'net_amount' => 949.99,
            'discount_lines' => [['name' => 'Half fee', 'amount' => 550, 'tuition' => true], ['name' => 'Merit', 'amount' => 100.01]]])->fresh();
        $this->assertEqualsWithDelta(949.99, array_sum($odd->netByFee()), 0.001);
        $this->assertEqualsWithDelta(497.61, $odd->netByFee()['Tuition Fee'], 0.02);

        $free = $this->halfFeeBill($student, '2026-06', ['discount' => 1600, 'net_amount' => 0, 'discount_lines' => [['name' => 'Merit', 'amount' => 1600]]]);
        $this->assertSame([], $free->fresh()->netByFee());
    }

    public function test_the_day_book_and_the_year_agree(): void
    {
        $admin   = $this->signIn('admin');
        $student = Student::first();
        [$april, $may, $june] = [$this->halfFeeBill($student, '2026-04'), $this->halfFeeBill($student, '2026-05'), $this->halfFeeBill($student, '2026-06')];
        $this->checkout([$april, $may], ['amount' => 2100, "book_numbers[{$student->id}]" => 900])->assertSessionHasNoErrors();
        $this->received($june, 1050, '2026-08-20');
        $this->received($this->bill($student, '2025-09'), 700, '2025-09-05');
        $category = ExpenseCategory::first();
        foreach ([[500, '2026-12-15'], [2000, '2026-12-16'], [90, '2025-09-01']] as $index => [$amount, $day]) {
            Expense::create(['institution_id' => $admin->institution_id, 'expense_category_id' => $category->id, 'number' => $index + 1, 'spent_on' => $day, 'payee' => 'KE', 'amount' => $amount, 'method' => 'cash']);
        }

        // One receipt for two months is one line.
        $table = $this->get(route('admin.fees.day-book'))->assertOk()->assertSee('Apr 2026, May 2026')->viewData('table');
        $this->assertSame(['Receipt', 'Admission no', 'Student', 'Class', 'Months', 'Tuition Fee', 'Annual Charges', 'Computer Fee', 'Total', 'Paid by', 'Received by'], $table->head);
        $this->assertCount(1, $table->rows);
        $this->assertSame('900', $table->rows[0][0][0]);
        $this->assertEquals([1100, 600, 400, 2100], array_slice($table->rows[0], 5, 4));

        // The month has a line for each day with money in or out.
        $table = $this->get(route('admin.fees.day-book', ['month' => '2026-12']))->assertOk()->viewData('table');
        $this->assertEquals([[1, 1100, 600, 400, 2100, 500, 1600], [0, 0, 0, 0, 0, 2000, -2000]], array_map(fn ($row) => array_slice($row, 1), $table->rows));
        $this->assertEquals(['Total', 1, 1100, 600, 400, 2100, 2500, -400], $table->foot[0]);

        // July to June: income by fee, spent, left over, running balance, then last year.
        $year = $this->get(route('admin.finance.year'))->assertOk()->assertSee('July 2026 to June 2027')->viewData('table');
        $this->assertCount(12, $year->rows);
        $this->assertEquals([550, 300, 200, 1050, 0, 1050, 1050, 0, 0], array_slice($year->rows[1], 1));
        $this->assertEquals([0, 0, 0, 0, 0, 0, 1050, 700, 90], array_slice($year->rows[2], 1));
        $this->assertEquals([1100, 600, 400, 2100, 2500, -400, 650, 0, 0], array_slice($year->rows[5], 1));
        $this->assertSame([null, null], array_slice($year->rows[6], 6, 2));
        $this->assertEquals([1650, 900, 600, 3150, 2500, 650, 650, 700, 90], array_slice($year->foot[0], 1));

        $file = tempnam(sys_get_temp_dir(), 'book');
        file_put_contents($file, $this->get(route('admin.fees.day-book.download'))->assertOk()->streamedContent());
        $cells = IOFactory::createReader('Xlsx')->load($file)->getActiveSheet()->toArray(null, false, false);
        unlink($file);
        $this->assertSame('Day Book, 15 Dec 2026', $cells[0][0]);
        $this->assertSame('900', $cells[2][0]);
        $this->assertEquals(2100, $cells[3][8]);

        // Fee staff who may not see the finances see no expenses.
        $admin->update(['role_id' => Role::where('name', 'Accountant')->value('id')]);
        $this->actingAs($admin->fresh());
        $this->assertNotContains('Spent', $this->get(route('admin.fees.day-book', ['month' => '2026-12']))->assertOk()->viewData('table')->head);
        $this->get(route('admin.finance.year'))->assertForbidden();
    }

    public function test_the_class_summary_counts_every_student_once(): void
    {
        $admin = $this->signIn('admin');
        AcademicYear::where('is_current', true)->update(['start_date' => '2026-04-01', 'end_date' => '2027-03-31']);
        $first = Student::first();
        $first->update(['admission_date' => '2024-04-01']);
        $first->user->update(['gender' => 'male']);
        $this->child(['tuition_discount_percent' => 50, 'admission_date' => '2026-05-01'], 'female');
        $free = $this->child(['tuition_discount_percent' => 100, 'admission_date' => '2026-04-01'], 'female');
        $this->bill($first, '2026-04');
        $this->received($this->bill($first, '2026-05'), 400, '2026-06-01');
        $gone = $this->child(['status' => 'withdrawn']);
        $this->bill($gone, '2026-04', ['net_amount' => 250]);

        $table = $this->get(route('admin.fees.class-summary'))->assertOk()->viewData('table');
        $this->assertSame(['Class', 'Boys', 'Girls', 'Students', 'Old', 'New', 'Full fee', 'Half fee', 'Free', 'Fee for a month', 'Owed now'], $table->head);
        // The first student is in a section, the others are only in the class.
        $this->assertEquals([[0, 2, 2, 0, 2, 0, 1, 1, 2500, 0], [1, 0, 1, 1, 0, 1, 0, 0, 5000, 1600]], array_map(fn ($row) => array_slice($row, 1), array_slice($table->rows, 0, 2)));
        $this->assertStringEndsWith(', no section', $table->rows[0][0][0]);
        $this->assertSame('Students who left', $table->rows[2][0]);
        $this->assertEquals([1, 2, 3, 1, 2, 1, 1, 1, 7500, 1850], array_slice($table->foot[0], 1));
        $this->get($table->rows[1][0][1])->assertOk()->assertSee($first->student_id)->assertDontSee($free->student_id);

        // What the school never entered is shown and not guessed.
        $free->update(['admission_date' => null]);
        $this->get(route('admin.fees.class-summary'))->assertSee('Admission date not entered');

        $admin->update(['campus_id' => Campus::create(['institution_id' => $admin->institution_id, 'name' => 'Gulshan'])->id]);
        $this->get(route('admin.fees.class-summary'))->assertOk()->assertSee('There are no active students yet.');
    }
}
