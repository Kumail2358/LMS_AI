<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Campus;
use App\Models\ClassFee;
use App\Models\ClassSection;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\SchoolTestCase;

/** The three pages that follow the office's own sheets: half fee, one payment for a family, and the class fee sheet. */
class ClassFeeSheetTest extends SchoolTestCase
{
    private function sibling(array $data = []): Student
    {
        $first = Student::first();
        $user  = User::factory()->create(['institution_id' => $first->institution_id, 'role_id' => $first->user->role_id]);
        $child = Student::create($data + ['user_id' => $user->id, 'institution_id' => $first->institution_id, 'campus_id' => $first->campus_id,
            'grade_level_id' => $first->grade_level_id, 'student_id' => "S-{$user->id}"]);
        $child->guardians()->attach($first->guardians->first());

        return $child;
    }

    private function bill(Student $student, string $month, array $data = []): Invoice
    {
        return Invoice::create($data + ['institution_id' => $student->institution_id, 'student_id' => $student->id, 'billing_month' => "{$month}-01",
            'amount' => 1000, 'net_amount' => 1000, 'due_date' => "{$month}-10"]);
    }

    private function checkout(array $invoices, array $input)
    {
        $page = route('admin.fee-checkout', ['student' => Student::first()->id]);
        $this->get($page);

        return $this->submitForm($page, route('admin.fees.group-payment.store', Student::first()), ['invoice_ids' => collect($invoices)->pluck('id')->all()] + $input);
    }

    public function test_half_fee_halves_the_tuition_only(): void
    {
        $this->signIn('admin');
        $student = Student::first();
        $annual  = FeeType::create(['institution_id' => $student->institution_id, 'name' => 'Annual Charges', 'frequency' => 'monthly', 'is_mandatory' => true]);
        ClassFee::create(['campus_id' => $student->campus_id, 'grade_level_id' => $student->grade_level_id, 'fee_type_id' => $annual->id, 'amount' => 300]);
        $run     = fn (string $month) => $this->submitForm(route('admin.fees.challans'), route('admin.fees.challans.store'), ['month' => $month])->assertSessionHas('success');
        $arrange = fn (array $input) => $this->submitForm(route('fees.student', $student), route('admin.fees.arrangement', $student), $input);

        $run('2027-01');
        $arrange(['tuition_discount_percent' => 101])->assertSessionHasErrors('tuition_discount_percent');
        $arrange(['tuition_discount_percent' => 50, 'update_from' => '2027-01'])->assertSessionHasNoErrors();
        $run('2027-02');

        // 5,000 tuition and 300 annual charges: both the challan already made and the new one.
        foreach (Invoice::where('student_id', $student->id)->get() as $challan) {
            $this->assertEquals([5300, 2500, 2800], [$challan->amount, $challan->discount, $challan->net_amount]);
            $this->assertSame('Half fee', $challan->discount_lines[0]['name']);
        }
        $this->get(route('fees.student', $student))->assertSeeInOrder(['Monthly Challan as Saved Now', 'Half fee', '2,500.00', '2,800.00']);

        // By hand, it takes from tuition and leaves other fees whole.
        foreach ([[FeeType::where('is_tuition', true)->first(), 500], [$annual, 1000]] as [$type, $net]) {
            $this->submitForm(route('admin.fees.invoice.create'), route('admin.fees.invoice.store'), ['student_ids' => [$student->id], 'fee_type_id' => $type->id,
                'amount' => 1000, 'due_date' => '2027-03-10', 'use_discounts' => 1])->assertSessionHasNoErrors();
            $this->assertEquals($net, Invoice::latest('id')->first()->net_amount);
        }

        // Without a fee marked as tuition nothing would come off, so the office is told.
        $tuition = FeeType::where('is_tuition', true)->sole();
        $this->submitForm(route('admin.fee-types'), route('admin.fee-types.update', $tuition), ['is_tuition' => null])->assertSessionHasNoErrors();
        $this->put(route('admin.fee-types.update', $tuition), ['frequency' => 'monthly']);
        $this->assertFalse($tuition->fresh()->is_tuition);
        $arrange([])->assertSessionHas('success', fn (string $text) => str_contains($text, 'No fee is marked as tuition'));
    }

    public function test_a_family_pays_together_and_each_child_gets_a_receipt(): void
    {
        $this->signIn('admin');
        [$first, $second] = [Student::first(), $this->sibling()];
        [$a, $b, $c, $d]  = [$this->bill($first, '2026-04'), $this->bill($first, '2026-05'), $this->bill($second, '2026-04'), $this->bill($second, '2026-05')];
        $page = route('admin.fee-checkout', ['student' => $first->id]);
        $this->get($page)->assertSeeInOrder([$first->user->name, $second->user->name, $second->student_id]);

        // Every child's vouchers are paid oldest first, and a family pays its vouchers in full.
        $this->checkout([$a, $d], ['amount' => 2000])->assertSessionHasErrors('invoice_ids');
        $this->checkout([$a, $c], ['amount' => 1500])->assertSessionHasErrors('amount');
        $this->assertSame(0, Payment::count());
        $this->assertSame('pending', $c->fresh()->status);

        $this->checkout([$a, $b, $c], ['amount' => 3000, 'method' => 'bank_transfer', 'transaction_id' => 'SLIP-1'])->assertSessionHasNoErrors();
        $this->assertSame(['SLIP-1', 'SLIP-1/2', 'SLIP-1/3'], Payment::orderBy('id')->pluck('transaction_id')->all());
        $this->assertSame([2, 1], [$a->payments()->first()->onReceipt()->count(), $c->payments()->first()->onReceipt()->count()]);
        $print = route('admin.fee-checkout.receipts', ['payments' => [$a->payments()->first()->id, $c->payments()->first()->id]]);
        $this->get($page)->assertSeeInOrder(['Payment complete', $first->user->name, 'Rs. 1,000.00', $second->user->name, 'Rs. 3,000.00', 'Print 2 Receipts', 'Still due: Rs. 1,000.00'])->assertSee($print);
        $this->get($print)->assertOk()->assertSeeInOrder([$first->user->name, 'Rs. 2,000.00', $second->user->name, 'Rs. 1,000.00']);

        // References made by the system start again for each child.
        $this->bill($first, '2026-06');
        $e = $this->bill($second, '2026-06');
        $this->checkout([$first->invoices()->unpaid()->sole(), $d, $e], ['amount' => 3000])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('/', $d->payments()->sole()->transaction_id);
        $this->assertStringEndsWith('/2', $e->payments()->sole()->transaction_id);

        $f = $this->bill($second, '2026-07');
        // The first child owes nothing now, but the counter still offers the other one, who may pay a part.
        $this->checkout([$f], ['amount' => 400])->assertSessionHasNoErrors();
        $this->assertSame('partial', $f->fresh()->status);
        $this->get($page)->assertSeeInOrder(['Payment complete', $second->user->name, 'Rs. 400.00']);
    }

    public function test_the_counter_refuses_bills_outside_the_family_or_campus(): void
    {
        $admin = $this->signIn('admin');
        $own   = $this->bill(Student::first(), '2026-04');
        $other = $this->sibling();
        $away  = $this->bill($other, '2026-04');
        $other->guardians()->detach();
        $pay   = fn () => $this->post(route('admin.fees.group-payment.store', Student::first()), ['invoice_ids' => [$own->id, $away->id], 'amount' => 2000, 'method' => 'cash', 'paid_at' => today()->toDateString()]);
        $pay()->assertSessionHasErrors('invoice_ids');

        $other->guardians()->attach(Student::first()->guardians->first());
        $other->update(['campus_id' => Campus::create(['institution_id' => $admin->institution_id, 'name' => 'Gulshan'])->id]);
        $away->update(['campus_id' => $other->campus_id]);
        $admin->update(['campus_id' => Student::first()->campus_id]);
        $pay()->assertSessionHasErrors('invoice_ids');
        $this->get(route('admin.fee-checkout', ['student' => Student::first()->id]))->assertDontSee($other->user->name);
        $this->assertSame(0, Payment::count());
    }

    public function test_the_class_sheet_shows_every_month(): void
    {
        $this->signIn('admin');
        AcademicYear::where('is_current', true)->update(['start_date' => '2026-04-01', 'end_date' => '2027-03-31']);
        $first  = Student::first();
        $second = $this->sibling(['tuition_discount_percent' => 50]);
        $old    = $this->bill($first, '2026-02', ['net_amount' => 250]);
        [$april, $may, $june] = [$this->bill($first, '2026-04'), $this->bill($first, '2026-05'), $this->bill($first, '2026-06')];
        $this->bill($second, '2026-04');
        // Left the school without owing anything, so not on the sheet.
        $gone = $this->sibling(['status' => 'withdrawn']);
        $this->checkout([$old, $april, $may], ['amount' => 1850])->assertSessionHasNoErrors();
        $number = $old->payments()->first()->receipt_number;

        $page = $this->get(route('admin.fees.sheet', ['class' => "g{$first->grade_level_id}"]))->assertOk()->assertDontSee($gone->student_id);
        // One receipt for three months has one number, the one printed on it.
        $this->assertSame(2, substr_count($page->getContent(), $number));
        $page->assertSee('Half fee')->assertSee(route('admin.fee-checkout', ['student' => $first->id, 'month' => '2026-06']));

        [$rows, $totals] = [$page->viewData('rows'), $page->viewData('totals')];
        $row = $rows->firstWhere('student.id', $first->id);
        $this->assertEquals([1000, 0], [$row['cells']['2026-04']['paid'], $row['cells']['2026-04']['due']]);
        $this->assertEquals([600, 400], [$row['cells']['2026-05']['paid'], $row['cells']['2026-05']['due']]);
        $this->assertNull($row['cells']['2026-07']);
        $this->assertEquals([2, 0, 1400], [$row['months'], $row['earlier'], $row['due']]);
        $this->assertEquals([1000, 1000, 2400], [$totals['2026-04']['paid'], $totals['2026-04']['due'], $page->viewData('due')]);

        // Opening June from the sheet ticks May and June.
        $this->assertEqualsCanonicalizing([$may->id, $june->id], $this->get(route('admin.fee-checkout', ['student' => $first->id, 'month' => '2026-06']))->viewData('ticked'));

        $this->get(route('admin.fees.sheet.print'))->assertOk()->assertSeeInOrder([$number, 'owes 400', 'Received', 'Still owed', '2,400']);
        $file = tempnam(sys_get_temp_dir(), 'sheet');
        file_put_contents($file, $this->get(route('admin.fees.sheet.download'))->assertOk()->streamedContent());
        $cells = collect(IOFactory::createReader('Xlsx')->load($file)->getActiveSheet()->toArray(null, false, false));
        unlink($file);
        $line = $cells->search(fn ($cells) => $cells[1] === $first->student_id);
        $this->assertEquals([1000, 600, 'X', null], array_slice($cells[$line], 5, 4));
        $this->assertSame([$number, "{$number} (owes 400)"], array_slice($cells[$line + 1], 5, 2));
        $this->assertEquals([2, 0, 1400], array_slice($cells[$line], 17, 3));
    }

    public function test_the_class_sheet_follows_sections_and_campuses(): void
    {
        $admin   = $this->signIn('admin');
        $section = ClassSection::first();
        $loner   = $this->sibling();
        $this->get(route('admin.fees.sheet', ['class' => "s{$section->id}"]))->assertOk()->assertDontSee($loner->student_id)->assertSee(Student::first()->student_id);
        // The class opened last comes back without a choice.
        $this->get(route('admin.fees.sheet'))->assertViewHas('key', "s{$section->id}");

        $admin->update(['campus_id' => Campus::create(['institution_id' => $admin->institution_id, 'name' => 'Gulshan'])->id]);
        $this->get(route('admin.fees.sheet', ['class' => "s{$section->id}"]))->assertOk()->assertSee('No student has a class yet.')->assertDontSee(Student::first()->student_id);
        $this->get(route('admin.fees.sheet.print'))->assertNotFound();

        foreach (['parent', 'student', 'teacher'] as $role) {
            $this->signIn($role);
            $this->get(route('admin.fees.sheet'))->assertForbidden();
        }
    }
}
