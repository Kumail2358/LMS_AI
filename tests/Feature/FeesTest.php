<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\ClassFee;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\SchoolTestCase;

/** Class fees, monthly challans, late fines, defaulters and receipts. */
class FeesTest extends SchoolTestCase
{
    private function pupil(array $data = []): Student
    {
        $first = Student::first();
        $user  = User::factory()->create(['institution_id' => $first->institution_id, 'role_id' => $first->user->role_id]);

        return Student::create($data + ['user_id' => $user->id, 'institution_id' => $first->institution_id, 'campus_id' => $first->campus_id,
            'grade_level_id' => $first->grade_level_id, 'student_id' => "S-{$user->id}"]);
    }

    private function runMonth(string $month, array $input = [])
    {
        return $this->submitForm(route('admin.fees.challans'), route('admin.fees.challans.store'), ['month' => $month] + $input);
    }

    private function bill(string $due, array $data = []): Invoice
    {
        $student = Student::first();

        return Invoice::create($data + ['institution_id' => $student->institution_id, 'student_id' => $student->id, 'fee_type_id' => FeeType::first()->id,
            'amount' => 1000, 'net_amount' => 1000, 'due_date' => $due]);
    }

    /** Fines count from a date in the past, so tests can bill for last week. */
    private function fineRule(array $rule): void
    {
        Institution::first()->update($rule + ['late_fine_from' => today()->subYear()]);
    }

    private function pay(Invoice $invoice, array $input = [])
    {
        return $this->submitForm(route('fees.invoice', $invoice), route('admin.fees.payment.store', $invoice), $input);
    }

    public function test_class_fees_are_saved_per_campus(): void
    {
        $this->signIn('admin');
        $grade   = GradeLevel::first();
        $tuition = FeeType::first();
        $campus  = Campus::create(['institution_id' => $grade->institution_id, 'name' => 'Gulshan']);
        $page    = route('admin.fees.classes', ['campus_id' => $campus->id]);
        $field   = "amounts[{$grade->id}][{$tuition->id}]";
        $here    = ClassFee::where('campus_id', $campus->id);
        $others  = ClassFee::where('campus_id', '!=', $campus->id)->count();

        $this->submitForm($page, route('admin.fees.classes.update'), [$field => 7500])->assertSessionHasNoErrors();
        $this->assertEquals(7500, $here->clone()->sole()->amount);

        $this->submitForm($page, route('admin.fees.classes.update'), [$field => -1])->assertSessionHasErrors();
        $this->submitForm($page, route('admin.fees.classes.update'), [$field => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, $here->count());
        $this->assertSame($others, ClassFee::count());
    }

    public function test_a_monthly_run_bills_each_active_student_once(): void
    {
        $this->signIn('admin');
        $first     = Student::first();
        $transport = FeeType::where('name', 'Transport Fee')->sole();
        $discount  = $this->pupil();
        $this->submitForm(route('fees.student', $discount), route('admin.fees.arrangement', $discount), [
            'fee_discount_percent' => 25, 'optional_fee_ids' => [$transport->id],
        ])->assertSessionHasNoErrors();
        $free     = $this->pupil(['fee_discount_percent' => 100]);
        $left     = $this->pupil(['status' => 'withdrawn']);
        $unpriced = $this->pupil(['grade_level_id' => GradeLevel::create(['institution_id' => $first->institution_id, 'name' => 'New class', 'order' => 99])->id]);

        $this->runMonth('2027-01')->assertSessionHasNoErrors()->assertSessionHas('success', '3 challan(s) created. 1 student(s) were left out because their class has no amount for these fees.');

        $bill = fn (Student $student) => Invoice::where('student_id', $student->id)->whereDate('billing_month', '2027-01-01')->sole();
        $this->assertEquals([5000, 0, 5000, 'pending'], [$bill($first)->amount, $bill($first)->discount, $bill($first)->net_amount, $bill($first)->status]);
        $this->assertEquals([7000, 1750, 5250], [$bill($discount)->amount, $bill($discount)->discount, $bill($discount)->net_amount]);
        $this->assertSame(['Tuition Fee', 'Transport Fee'], $bill($discount)->items->pluck('name')->all());
        $this->assertSame('paid', $bill($free)->status);
        $this->assertSame(0, Invoice::whereIn('student_id', [$left->id, $unpriced->id])->count());

        // Again: only a student who joined since gets one, at the new price.
        ClassFee::where('fee_type_id', '!=', $transport->id)->update(['amount' => 6000]);
        $new = $this->pupil();
        $this->runMonth('2027-01')->assertSessionHas('success');
        $this->assertSame(4, Invoice::count());
        $this->assertEquals(6000, $bill($new)->net_amount);
        $this->assertEquals(5000, $bill($first)->net_amount);

        // Undoing the month keeps what has been paid.
        $this->pay($bill($first), ['amount' => 100])->assertSessionHasNoErrors();
        $this->delete(route('admin.fees.challans.destroy'), ['campus_id' => $first->campus_id, 'month' => '2027-01'])->assertSessionHas('success', '3 challan(s) deleted. 1 with payments were kept.');
        $this->assertSame([$first->id], Invoice::pluck('student_id')->all());
    }

    public function test_a_run_stays_inside_the_school_and_campus(): void
    {
        $admin  = $this->signIn('admin');
        $campus = Campus::create(['institution_id' => $admin->institution_id, 'name' => 'Gulshan']);
        $other  = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $data   = ['campus_id' => $campus->id, 'month' => '2027-01', 'due_date' => today()->toDateString(),
            'fee_type_ids' => [FeeType::first()->id], 'grade_level_ids' => [GradeLevel::first()->id]];

        $this->post(route('admin.fees.challans.store'), $data)->assertSessionHas('error');
        $this->post(route('admin.fees.challans.store'), ['campus_id' => Campus::where('institution_id', $other->id)->value('id') ?? 0] + $data)->assertSessionHasErrors('campus_id');
        $foreign = FeeType::create(['institution_id' => $other->id, 'name' => 'Theirs']);
        $this->post(route('admin.fees.challans.store'), ['fee_type_ids' => [$foreign->id]] + $data)->assertSessionHasErrors('fee_type_ids.0');
        $this->assertSame(0, Invoice::count());

        $admin->update(['campus_id' => $campus->id]);
        $main = Student::first()->campus_id;
        $this->get(route('admin.fees.classes', ['campus_id' => $main]))->assertNotFound();
        $this->get(route('admin.fees.challans.print', ['campus_id' => $main, 'month' => '2027-01']))->assertSessionHasErrors('campus_id');
        $this->put(route('admin.fees.arrangement', Student::first()), ['fee_discount_percent' => 100])->assertForbidden();
    }

    public function test_a_printed_challan_shows_fees_and_earlier_dues(): void
    {
        $this->signIn('admin');
        $this->submitForm(route('admin.fees.settings'), route('admin.fees.settings.update'), [
            'late_fine_type' => 'per_day', 'late_fine_amount' => 50, 'late_fine_max' => 500, 'challan_note' => 'Account 123',
        ])->assertSessionHasNoErrors();
        $this->bill(today()->subMonth()->toDateString());
        $this->runMonth('2027-01');
        $run = ['campus_id' => Student::first()->campus_id, 'month' => '2027-01'];

        $this->get(route('admin.fees.challans.print', $run))->assertOk()
            ->assertSeeInOrder(['Bank Copy', 'January 2027 Fees', 'Tuition Fee', '5,000.00', 'Unpaid from earlier bills', '1,000.00', '6,000.00', 'up to', 'Account 123', 'School Copy', 'Parent Copy']);
        $this->get(route('admin.fees.challans.print', $run + ['grade_level_id' => 999999]))->assertSee('no unpaid challans');

        $invoice = Invoice::whereNotNull('billing_month')->sole();
        $this->signIn('parent');
        $this->get(route('fees.invoice.print', $invoice))->assertOk()->assertSee($invoice->invoice_number);
        $this->get(route('fees.index'))->assertOk()->assertSee('January 2027 Fees')->assertDontSee('Fee Arrangement');
    }

    public function test_late_fines_follow_the_rule_and_do_not_add_up(): void
    {
        $this->signIn('admin');
        $late    = $this->bill(today()->subDays(10)->toDateString());
        $current = $this->bill(today()->toDateString());

        // Turning fines on does not touch bills that were already due.
        $this->submitForm(route('admin.fees.settings'), route('admin.fees.settings.update'), ['late_fine_type' => 'fixed', 'late_fine_amount' => 200]);
        $this->artisan('fees:late-fines')->assertSuccessful();
        $this->assertEquals(0, $late->fresh()->late_fine);

        $this->fineRule(['late_fine_type' => 'per_day', 'late_fine_amount' => 50, 'late_fine_grace_days' => 3]);
        $this->submitForm(route('admin.fees.settings'), route('admin.fees.late-fines.apply'))->assertSessionHas('success', 'Late fines are up to date. 1 invoice(s) changed.');
        $this->assertEquals([350, 1350], [$late->fresh()->late_fine, $late->fresh()->net_amount]);
        $this->assertSame(0, Invoice::applyLateFines());
        $this->assertEquals(0, $current->fresh()->late_fine);

        $this->fineRule(['late_fine_max' => 300]);
        Invoice::applyLateFines();
        $this->assertEquals(1300, $late->fresh()->net_amount);

        $this->fineRule(['late_fine_type' => 'fixed', 'late_fine_amount' => 200]);
        Invoice::applyLateFines();
        $this->assertEquals(1200, $late->fresh()->net_amount);

        $this->submitForm(route('fees.invoice', $late), route('admin.fees.late-fine.waive', $late))->assertSessionHasNoErrors();
        Invoice::applyLateFines();
        $this->assertEquals([0, 1000], [$late->fresh()->late_fine, $late->fresh()->net_amount]);
    }

    public function test_a_payment_is_judged_by_the_day_it_came_in(): void
    {
        $this->signIn('admin');
        $this->fineRule(['late_fine_type' => 'per_day', 'late_fine_amount' => 50]);
        $invoice = $this->bill(today()->subDays(10)->toDateString());
        Invoice::applyLateFines();
        $this->assertEquals(1500, $invoice->fresh()->net_amount);

        // Money received on the due date but typed in today carries no fine.
        $onTime = today()->subDays(10)->toDateString();
        $this->pay($invoice, ['paid_at' => $onTime])->assertSessionHasErrors('amount');
        $this->assertEquals(1500, $invoice->fresh()->net_amount);
        $this->pay($invoice, ['paid_at' => $onTime, 'amount' => 1000])->assertSessionHasNoErrors();
        $this->assertEquals(['paid', 0, 1000], [$invoice->fresh()->status, $invoice->fresh()->late_fine, $invoice->fresh()->net_amount]);

        // Removing a fine after part of it was paid never leaves a negative balance.
        $second = $this->bill(today()->subDays(10)->toDateString());
        Invoice::applyLateFines();
        $this->pay($second, ['amount' => 1200])->assertSessionHasNoErrors();
        $this->submitForm(route('fees.invoice', $second), route('admin.fees.late-fine.waive', $second));
        $this->assertEquals(['paid', 200, 0], [$second->fresh()->status, $second->fresh()->late_fine, $second->fresh()->amountDue()]);
    }

    public function test_defaulters_are_listed_by_student(): void
    {
        $this->signIn('admin');
        $student = Student::first();
        $this->bill(today()->subDays(40)->toDateString());
        $part = $this->bill(today()->subDays(5)->toDateString());
        $this->pay($part, ['amount' => 400]);
        $this->bill(today()->toDateString());
        $student->user->update(['name' => '=1+1']);

        $this->get(route('admin.fees.defaulters'))->assertOk()->assertSee('1 student(s) owe')->assertSee('1,600.00')
            ->assertSee(today()->subDays(40)->format('M d, Y'));
        $this->get(route('admin.fees.defaulters', ['grade_level_id' => 999999]))->assertSee('Nobody owes');

        file_put_contents($file = tempnam(sys_get_temp_dir(), 'due'), $this->get(route('admin.fees.defaulters.download'))->assertOk()->streamedContent());
        $sheet = IOFactory::load($file)->getActiveSheet();
        unlink($file);
        $this->assertSame('=1+1', $sheet->getCell('A2')->getValue());
        $this->assertSame('s', $sheet->getCell('A2')->getDataType());
        $this->assertEquals([2, 1600], [$sheet->getCell('G2')->getValue(), $sheet->getCell('I2')->getValue()]);
    }

    public function test_receipts_open_for_the_family_and_nobody_else(): void
    {
        $this->signIn('admin');
        $invoice = $this->bill(today()->toDateString());
        $this->pay($invoice, ['amount' => 400]);
        $payment = Payment::sole();
        $url     = route('fees.receipt', $payment);
        $this->get(route('fees.invoice', $invoice))->assertSee($url)->assertDontSee('Delete Invoice');
        $this->delete(route('admin.fees.invoice.destroy', $invoice))->assertSessionHasErrors('invoice');

        $this->signIn('parent');
        $this->get($url)->assertOk()->assertSee($payment->receipt_number)->assertSee('400.00')->assertSee('600.00');
        $this->delete(route('admin.fees.late-fine.waive', $invoice))->assertForbidden();
        $this->signIn('teacher');
        $this->get($url)->assertForbidden();
        $this->actingAs($this->pupil()->user)->get($url)->assertForbidden();

        $this->signIn('admin');
        $mistake = $this->bill(today()->toDateString());
        $this->submitForm(route('fees.invoice', $mistake), route('admin.fees.invoice.destroy', $mistake))->assertSessionHasNoErrors();
        $this->assertModelMissing($mistake);
    }

    private function collect(Student $student, array $invoices, array $input = [])
    {
        return $this->submitForm(route('fees.student', $student), route('admin.fees.group-payment.store', $student),
            ['invoice_ids' => collect($invoices)->pluck('id')->all()] + $input);
    }

    public function test_several_vouchers_are_paid_together_oldest_first(): void
    {
        $this->signIn('admin');
        $student = Student::first();
        // Billed late, so its due date is after February's, but January still comes first.
        $january  = $this->bill(today()->addDays(9)->toDateString(), ['billing_month' => '2026-01-01', 'fee_type_id' => null]);
        $february = $this->bill(today()->addDays(5)->toDateString(), ['billing_month' => '2026-02-01', 'fee_type_id' => null]);
        $march    = $this->bill(today()->addDays(7)->toDateString(), ['billing_month' => '2026-03-01', 'fee_type_id' => null]);

        $this->get(route('fees.student', $student))->assertSeeInOrder(['Collect Payment', 'Pay all (Rs. 3,000.00)', 'January 2026 Fees', 'February 2026 Fees', 'March 2026 Fees']);

        $this->collect($student, [], ['amount' => 1000])->assertSessionHasErrors('invoice_ids');
        $this->collect($student, [$january, $march], ['amount' => 2000])->assertSessionHasErrors('invoice_ids');
        $this->collect($student, [$january, $february], ['amount' => 2000.01])->assertSessionHasErrors('amount');
        $this->assertSame(0, Payment::count());

        $this->collect($student, [$february, $january], ['amount' => 1600, 'transaction_id' => 'SLIP-9'])->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Payment of Rs. 1,600.00 recorded. It did not cover 1 of the chosen voucher(s) in full.');
        $this->assertSame(['paid', 'partial', 'pending'], [$january->fresh()->status, $february->fresh()->status, $march->fresh()->status]);
        $this->assertSame(['SLIP-9', 'SLIP-9/2'], Payment::orderBy('id')->pluck('transaction_id')->all());

        // The first voucher is gone from the list, so an old page cannot pay it again.
        $this->post(route('admin.fees.group-payment.store', $student), ['invoice_ids' => [$january->id, $february->id], 'amount' => 400, 'method' => 'cash', 'paid_at' => today()->toDateString()])->assertSessionHasErrors('invoice_ids');
        $this->collect($student, [$february, $march], ['amount' => 1400, 'transaction_id' => 'SLIP-9'])->assertSessionHasErrors('transaction_id');
        $this->collect($student, [$february, $march], ['amount' => 1400, 'transaction_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, Invoice::unpaid()->count());
        $this->assertEquals(3000, Payment::sum('amount'));

        // Either payment opens the one receipt.
        foreach (Payment::orderBy('id')->take(2)->get() as $payment) {
            $this->get(route('fees.receipt', $payment))->assertOk()->assertSee(Payment::orderBy('id')->first()->receipt_number)
                ->assertSeeInOrder(['January 2026 Fees', '1,000.00', 'February 2026 Fees', '600.00', 'Amount received', '1,600.00']);
        }
        $this->get(route('fees.student', $student))->assertDontSee('Collect Payment');
    }

    public function test_a_group_payment_is_judged_by_the_day_it_came_in(): void
    {
        $this->signIn('admin');
        $this->fineRule(['late_fine_type' => 'per_day', 'late_fine_amount' => 50]);
        $bills = [$this->bill(today()->subDays(10)->toDateString()), $this->bill(today()->subDays(4)->toDateString())];
        Invoice::applyLateFines();
        $student = Student::first();

        $this->get(route('fees.student', $student))->assertSee('Pay all (Rs. 2,700.00)');
        $input = ['paid_at' => today()->subDays(4)->toDateString()];
        $this->collect($student, $bills, $input + ['amount' => 2700])->assertSessionHasErrors('amount');
        $this->assertEquals(2700, Invoice::sum('net_amount'));
        $this->collect($student, $bills, $input + ['amount' => 2300])->assertSessionHasNoErrors();
        $this->assertSame(['paid', 'paid'], Invoice::pluck('status')->all());
        $this->assertEquals([300, 0], Invoice::orderBy('id')->pluck('late_fine')->map(fn ($fine) => (float) $fine)->all());
    }

    public function test_only_the_fee_office_of_the_campus_takes_group_payments(): void
    {
        $student = Student::first();
        $data    = ['invoice_ids' => [$this->bill(today()->toDateString())->id], 'amount' => 1000, 'method' => 'cash', 'paid_at' => today()->toDateString()];

        foreach (['parent', 'student', 'teacher'] as $role) {
            $this->signIn($role);
            $this->post(route('admin.fees.group-payment.store', $student), $data)->assertForbidden();
        }
        $this->signIn('parent');
        $this->get(route('fees.index'))->assertOk()->assertDontSee('Collect Payment');

        $admin = $this->signIn('admin');
        $admin->update(['campus_id' => Campus::create(['institution_id' => $admin->institution_id, 'name' => 'Gulshan'])->id]);
        $this->post(route('admin.fees.group-payment.store', $student), $data)->assertForbidden();
        $this->put(route('admin.fees.challans.automatic'), ['automatic' => 0, 'challan_day' => 1, 'challan_due_days' => 10])->assertForbidden();

        // Another student's voucher cannot be slipped in.
        $admin->update(['campus_id' => null]);
        $this->post(route('admin.fees.group-payment.store', $this->pupil()), $data)->assertSessionHasErrors('invoice_ids');
        $this->assertSame(0, Payment::count());
    }

    public function test_challans_are_made_every_month_once_turned_on(): void
    {
        $this->travelTo('2027-01-20 10:00');
        $this->signIn('admin');
        $school  = Institution::first();
        $student = Student::first();
        $set     = fn (array $input) => $this->submitForm(route('admin.fees.challans'), route('admin.fees.challans.automatic'), $input)->assertSessionHasNoErrors();
        $night   = function (string $date, int $created) {
            $this->travelTo("{$date} 00:45");
            $this->artisan('fees:monthly-challans')->expectsOutput("{$created} challan(s) created.")->assertSuccessful();
        };

        $night('2027-01-20', 0);

        // The 5th has passed, so it starts next month.
        $set(['automatic' => 1, 'challan_day' => 5, 'challan_due_days' => 7]);
        $this->assertSame('2027-02-05', $school->fresh()->next_challans_on->toDateString());
        $night('2027-02-04', 0);
        $night('2027-02-05', 1);
        $night('2027-02-06', 0);
        $bill = Invoice::sole();
        $this->assertSame(['2027-02-01', '2027-02-12'], [$bill->billing_month->toDateString(), $bill->due_date->toDateString()]);

        // Months missed while the server was off are made up, and a month made by hand is not billed twice.
        $this->travelTo('2027-03-01 10:00');
        $this->runMonth('2027-03')->assertSessionHas('success');
        $night('2027-04-06', 1);
        $this->assertSame(['2027-02', '2027-03', '2027-04'], $student->invoices()->orderBy('billing_month')->get()->map(fn ($invoice) => $invoice->billing_month->format('Y-m'))->all());

        // Only fees charged monthly are included.
        foreach (FeeType::all() as $type) {
            $this->submitForm(route('admin.fee-types'), route('admin.fee-types.update', $type), ['frequency' => 'annually'])->assertSessionHasNoErrors();
        }
        $this->get(route('admin.fees.challans'))->assertSee('No fee is set to Monthly yet');
        $night('2027-05-05', 0);

        $set(['automatic' => 0]);
        $this->assertNull($school->fresh()->next_challans_on);
    }

    public function test_the_students_page_shows_dues_and_marks_past_due_students(): void
    {
        $admin = $this->signIn('admin');
        $page  = route('admin.students');
        $this->get($page)->assertOk()->assertSee('Total Dues')->assertSee('Rs. 0.00')->assertDontSee('bg-red-50 hover:bg-red-100');

        // Owed but not late yet.
        $this->bill(today()->toDateString(), ['net_amount' => 700]);
        $this->get($page)->assertSee('Rs. 700.00')->assertDontSee('bg-red-50 hover:bg-red-100');

        // Part of a late bill is paid, and a paid bill does not count.
        $this->pay($this->bill(today()->subDays(5)->toDateString()), ['amount' => 400])->assertSessionHasNoErrors();
        $this->bill(today()->subDays(5)->toDateString(), ['status' => 'paid']);
        $this->pupil();
        $html = $this->get($page)->assertSee('Rs. 1,300.00')->assertSee('Rs. 600.00 past due')->getContent();
        $this->assertSame(1, substr_count($html, 'bg-red-50 hover:bg-red-100'));

        // Staff who may not see fees see neither the amount nor the colour.
        $role = Role::create(['name' => 'Front desk', 'institution_id' => $admin->institution_id, 'permissions' => ['students.view']]);
        $this->actingAs(User::factory()->create(['institution_id' => $admin->institution_id, 'role_id' => $role->id]));
        $this->get($page)->assertOk()->assertDontSee('Total Dues')->assertDontSee('1,300.00')->assertDontSee('bg-red-50 hover:bg-red-100');
    }

    public function test_the_students_page_sorts_by_any_column_across_pages(): void
    {
        $admin = $this->signIn('admin');
        $first = Student::first();
        $first->user->update(['name' => 'Mid Student']);
        $low = $this->pupil(['grade_level_id' => GradeLevel::orderBy('order')->first()->id]);
        $low->user->update(['name' => 'Zed Student']);
        $top = $this->pupil(['grade_level_id' => GradeLevel::orderByDesc('order')->first()->id]);
        $top->user->update(['name' => 'Abe Student']);

        // The bigger bill is mostly paid, so its student owes less.
        $this->pay($this->bill(today()->toDateString()), ['amount' => 900])->assertSessionHasNoErrors();
        $this->bill(today()->toDateString(), ['student_id' => $low->id, 'net_amount' => 500]);

        $order = fn (string $sort, string $direction) => $this->get(route('admin.students', compact('sort', 'direction')))->assertOk()
            ->viewData('students')->pluck('id')->all();
        $this->assertSame([$top->id, $first->id, $low->id], $order('name', 'asc'));
        $this->assertSame([$low->id, $first->id, $top->id], $order('name', 'desc'));
        $this->assertSame([$low->id, $first->id, $top->id], $order('grade', 'asc'));
        $this->assertSame([$low->id, $first->id, $top->id], $order('dues', 'desc'));
        $this->assertSame($first->id, $order('parent', 'desc')[0]);
        $this->assertSame([$top->id, $low->id, $first->id], $order('password', 'desc'));

        // More than one page: the highest dues come first on page 1, and links and filters keep the order.
        for ($i = 0; $i < 25; $i++) {
            $this->pupil();
        }
        $page = $this->get(route('admin.students', ['sort' => 'dues', 'direction' => 'desc', 'search' => 'e']))->assertOk();
        $this->assertSame($low->id, $page->viewData('students')->first()->id);
        $page->assertSee('aria-sort="descending"', false)->assertSee('<input type="hidden" name="sort" value="dues">', false)->assertSee('sort=dues&amp;direction=asc&amp;search=e', false);

        // Staff who may not see fees cannot learn who owes the most from the order.
        $role = Role::create(['name' => 'Front desk', 'institution_id' => $admin->institution_id, 'permissions' => ['students.view']]);
        $this->actingAs(User::factory()->create(['institution_id' => $admin->institution_id, 'role_id' => $role->id]));
        $this->assertSame($order('', ''), $order('dues', 'desc'));
    }
}
