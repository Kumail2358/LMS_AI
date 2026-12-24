<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\ClassFee;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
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
}
