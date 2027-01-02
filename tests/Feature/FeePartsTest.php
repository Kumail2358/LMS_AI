<?php

namespace Tests\Feature;

use App\Models\ClassFee;
use App\Models\FeeType;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Scholarship;
use App\Models\Student;
use App\Models\User;
use App\Support\FeeShares;
use Tests\SchoolTestCase;

/** A monthly fee made of parts: scholarships for some of them, and optional ones turned on and off. The demo student pays 5,000 tuition. */
class FeePartsTest extends SchoolTestCase
{
    private function fee(string $name, float $amount, bool $everyone = true): FeeType
    {
        $student = Student::first();
        $type    = FeeType::firstOrCreate(['institution_id' => $student->institution_id, 'name' => $name], ['frequency' => 'monthly', 'is_mandatory' => $everyone]);
        ClassFee::updateOrCreate(['campus_id' => $student->campus_id, 'grade_level_id' => $student->grade_level_id, 'fee_type_id' => $type->id], ['amount' => $amount]);

        return $type;
    }

    private function bill(string $month): Invoice
    {
        $this->submitForm(route('admin.fees.challans'), route('admin.fees.challans.store'), ['month' => $month])->assertSessionHas('success');

        return Invoice::whereDate('billing_month', "{$month}-01")->where('student_id', Student::first()->id)->sole();
    }

    /** @param int[]|null $fees */
    private function hold(string $name, array $data, ?array $fees = null): Scholarship
    {
        $scholarship = Scholarship::create($data + ['institution_id' => Student::first()->institution_id, 'name' => $name]);
        $scholarship->feeTypes()->sync($fees ?? []);
        $scholarship->students()->attach(Student::first(), ['awarded_date' => '2027-01-01']);

        return $scholarship;
    }

    public function test_a_scholarship_takes_only_from_its_fees(): void
    {
        $this->signIn('admin');
        $student = Student::first();
        $tuition = FeeType::where('is_tuition', true)->sole();
        $lab     = $this->fee('Lab Fee', 1000);
        $this->fee('Transport Fee', 2000);
        $student->optionalFees()->attach(FeeType::where('name', 'Transport Fee')->sole());

        // Added on the page, where tuition is ticked from the start.
        $this->submitForm(route('admin.fees.scholarships'), route('admin.fees.scholarships.store'), ['name' => 'Merit', 'kind' => 'percent', 'value' => 50])
            ->assertSessionHasNoErrors();
        $merit = Scholarship::where('name', 'Merit')->sole();
        $this->assertSame([$tuition->id], $merit->feeTypes->modelKeys());
        $merit->students()->attach($student, ['awarded_date' => '2027-01-01']);
        $this->get(route('admin.fees.scholarships'))->assertSee('off Tuition Fee');

        $january = $this->bill('2027-01');
        $this->assertEquals([8000, 2500, 5500], [$january->amount, $january->discount, $january->net_amount]);
        $this->assertEquals(['Tuition Fee' => 2500, 'Lab Fee' => 1000, 'Transport Fee' => 2000], $january->netByFee());

        // It is changed to the lab fee, and the unpaid bill follows.
        $edit = fn (array $input) => $this->submitForm(route('admin.fees.scholarships.show', $merit), route('admin.fees.scholarships.update', $merit), $input);
        $edit(['fee_type_ids' => [$lab->id], 'update_from' => '2027-01'])->assertSessionHas('success', fn (string $text) => str_contains($text, '1 unpaid bill(s) changed'));
        $this->assertEquals([500, 7500], [$january->fresh()->discount, $january->fresh()->net_amount]);
        $this->assertEquals(['Tuition Fee' => 5000, 'Lab Fee' => 500, 'Transport Fee' => 2000], $january->fresh()->netByFee());
        $this->get(route('fees.student', $student))->assertSee('Off Lab Fee.');

        // Without a month only new bills follow. The whole bill is still possible.
        $edit(['takes_from' => 'all', 'update_from' => ''])->assertSessionHasNoErrors();
        $this->assertEquals(500, $january->fresh()->discount);
        $this->assertEquals(4000, $this->bill('2027-02')->discount);

        $edit(['takes_from' => 'chosen', 'fee_type_ids' => []])->assertSessionHasErrors('fee_type_ids');
        $theirs = FeeType::create(['institution_id' => Institution::create(['name' => 'Other', 'code' => 'OTH'])->id, 'name' => 'Theirs']);
        $edit(['takes_from' => 'chosen', 'fee_type_ids' => [$theirs->id]])->assertSessionHasErrors('fee_type_ids.0');
    }

    public function test_discounts_never_take_more_than_their_fees(): void
    {
        $this->signIn('admin');
        $tuition = FeeType::where('is_tuition', true)->sole();
        $lab     = $this->fee('Lab Fee', 1000);
        Student::first()->update(['tuition_discount_percent' => 50]);
        $this->hold('Whole', ['discount_amount' => 300]);
        $full = $this->hold('Full', ['discount_percent' => 100], [$tuition->id]);
        $this->hold('Ride', ['discount_amount' => 900], [FeeType::where('name', 'Transport Fee')->sole()->id]);

        // Half fee leaves 2,500 of the tuition for the full scholarship. The ride takes nothing, as there is no transport on the bill.
        $bill = $this->bill('2027-01');
        $this->assertEquals([['Half fee', 2500], ['Full', 2500], ['Whole', 300]], array_map(fn ($line) => [$line['name'], $line['amount']], $bill->discount_lines));
        $this->assertEquals(['Lab Fee' => 700], $bill->netByFee());

        // A bill made by hand for another fee is left alone by the tuition scholarship.
        $full->students()->updateExistingPivot(Student::first()->id, ['awarded_date' => '2027-03-01']);
        foreach ([[$lab, 700], [$tuition, 0]] as [$type, $net]) {
            $this->submitForm(route('admin.fees.invoice.create'), route('admin.fees.invoice.store'), ['student_ids' => [Student::first()->id],
                'fee_type_id' => $type->id, 'amount' => 1000, 'due_date' => '2027-03-10', 'use_discounts' => 1])->assertSessionHasNoErrors();
            $this->assertEquals($net, Invoice::latest('id')->first()->net_amount);
        }
    }

    public function test_shares_add_up_to_the_discount(): void
    {
        $shares = new FeeShares([['id' => 1, 'tuition' => true, 'amount' => 100], ['id' => 2, 'tuition' => false, 'amount' => 100], ['id' => 3, 'tuition' => false, 'amount' => '100.00']]);
        $this->assertSame(100.0, $shares->take(100));
        $this->assertSame(20000, array_sum($shares->left()));
        $this->assertSame($shares->left()[0] / 100, $shares->take(500, ['tuition' => true]));
        $this->assertSame(0.0, $shares->take(50, ['fees' => [9]]));
        $this->assertEquals(200, $shares->total(['fees' => [1, 3]]));
    }

    public function test_optional_fees_are_turned_on_and_off_for_a_class(): void
    {
        $this->signIn('admin');
        $student   = Student::first();
        $transport = FeeType::where('name', 'Transport Fee')->sole();
        $user      = User::factory()->create(['institution_id' => $student->institution_id, 'role_id' => $student->user->role_id]);
        $other     = Student::create(['user_id' => $user->id, 'institution_id' => $student->institution_id, 'campus_id' => $student->campus_id,
            'grade_level_id' => $student->grade_level_id, 'student_id' => 'S-2']);
        $other->optionalFees()->attach($transport);
        $bill = $this->bill('2027-01');
        $this->assertEquals(5000, $bill->net_amount);

        $page = route('admin.fees.optional', ['grade_level_id' => $student->grade_level_id, 'campus_id' => $student->campus_id]);
        $save = fn (array $input) => $this->submitForm($page, route('admin.fees.optional.update'), $input);
        $this->get($page)->assertSee('2,000.00');

        $save([])->assertSessionHas('success', 'Nothing was changed.');
        $save(["fees[{$student->id}][0]" => $transport->id, 'update_from' => '2027-01'])->assertSessionHas('success', fn (string $text) => str_contains($text, 'for 1 student(s). 1 unpaid bill(s)'));
        $this->assertEquals(7000, $bill->fresh()->net_amount);
        $this->assertTrue($other->fresh()->optionalFees->contains($transport));

        // Off again, for new bills only.
        $this->put(route('admin.fees.optional.update'), ['student_ids' => [$student->id]])->assertSessionHasNoErrors();
        $this->assertEquals(7000, $bill->fresh()->net_amount);
        $this->assertEquals(5000, $this->bill('2027-02')->net_amount);

        // 0 turns it off for the whole class, and keeps who had it.
        $this->submitForm(route('admin.fees.classes', ['campus_id' => $student->campus_id]), route('admin.fees.classes.update'), ["amounts[{$student->grade_level_id}][{$transport->id}]" => 0]);
        $this->get($page)->assertSee('Off for this class');
        $this->bill('2027-03');
        $this->assertEquals(5000, $other->invoices()->whereDate('billing_month', '2027-03-01')->sole()->net_amount);

        // A mandatory fee cannot be handed out here, and neither can another campus's students.
        $this->put(route('admin.fees.optional.update'), ['student_ids' => [$student->id], 'fees' => [$student->id => [FeeType::where('is_tuition', true)->sole()->id]]])->assertSessionHasErrors();
        $this->put(route('admin.fees.optional.update'), ['student_ids' => [99999]])->assertSessionHasErrors('student_ids.0');
        foreach (['teacher', 'parent', 'student'] as $role) {
            $this->signIn($role);
            $this->get($page)->assertForbidden();
            $this->put(route('admin.fees.optional.update'), ['student_ids' => [$student->id]])->assertForbidden();
        }
    }

    public function test_the_usual_fees_are_added_with_one_click_and_a_fee_can_become_optional(): void
    {
        $this->signIn('admin');
        $page = route('admin.fee-types');
        // The demo school has tuition and transport already.
        $this->submitForm($page, route('admin.fee-types.store'))->assertSessionHasNoErrors();
        $paper = FeeType::where('name', 'Paper / Lab / Exam Fee')->sole();
        $this->assertSame(['monthly', true, false], [$paper->frequency, $paper->is_mandatory, $paper->is_tuition]);
        $this->get($page)->assertDontSee('Add a usual monthly fee');

        // Nobody's fee changes until the office turns it off for them.
        $this->submitForm($page, route('admin.fee-types.update', $paper), ['is_mandatory' => '0'])->assertSessionHas('success', fn (string $text) => str_contains($text, 'optional now'));
        $this->assertFalse($paper->fresh()->is_mandatory);
        $this->assertTrue(Student::first()->optionalFees->contains($paper));
    }
}
