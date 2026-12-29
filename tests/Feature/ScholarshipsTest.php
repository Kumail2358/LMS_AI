<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\ClassFee;
use App\Models\FeeType;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Scholarship;
use App\Models\Student;
use Tests\SchoolTestCase;

/** Scholarships, who holds them, and what they take off monthly challans. The demo student pays 5,000 a month. */
class ScholarshipsTest extends SchoolTestCase
{
    private function scholarship(string $name, array $data): Scholarship
    {
        return Scholarship::create($data + ['institution_id' => Student::first()->institution_id, 'name' => $name]);
    }

    private function give(Scholarship $scholarship, string $from, ?string $until = null)
    {
        $student = Student::first();

        return $this->submitForm(route('fees.student', $student), route('admin.fees.scholarships.give'),
            ['scholarship_id' => $scholarship->id, 'from' => $from, 'until' => $until ?? '']);
    }

    private function bill(string $month): Invoice
    {
        $this->submitForm(route('admin.fees.challans'), route('admin.fees.challans.store'), ['month' => $month])->assertSessionHas('success');

        return Invoice::whereDate('billing_month', "{$month}-01")->where('student_id', Student::first()->id)->sole();
    }

    public function test_the_admin_adds_edits_and_deletes_scholarships(): void
    {
        $this->signIn('admin');
        $list = route('admin.fees.scholarships');
        $add  = fn (array $input) => $this->submitForm($list, route('admin.fees.scholarships.store'), $input);

        $add(['name' => 'Merit', 'kind' => 'percent', 'value' => 101])->assertSessionHasErrors('value');
        $add(['name' => 'Merit', 'kind' => 'percent', 'value' => 25])->assertSessionHasNoErrors();
        $add(['name' => 'Merit', 'kind' => 'amount', 'value' => 500])->assertSessionHasErrors('name');
        $add(['name' => 'Need', 'kind' => 'amount', 'value' => 1500])->assertSessionHasNoErrors();
        $this->get($list)->assertSeeInOrder(['Merit', '25%', 'Need', 'Rs. 1,500.00']);

        // Changing the type leaves nothing of the old one behind.
        $merit = Scholarship::where('name', 'Merit')->sole();
        $page  = route('admin.fees.scholarships.show', $merit);
        $this->submitForm($page, route('admin.fees.scholarships.update', $merit), ['kind' => 'amount', 'value' => 300])->assertSessionHasNoErrors();
        $this->assertEquals([0, 300, true], [$merit->refresh()->discount_percent, $merit->discount_amount, $merit->is_active]);

        $this->submitForm($page, route('admin.fees.scholarships.give'), ['student_ids' => [Student::first()->id]])->assertSessionHasNoErrors();
        $this->get($page)->assertSee('Students with this scholarship (1)')->assertDontSee('Delete Scholarship');
        $this->delete(route('admin.fees.scholarships.destroy', $merit))->assertSessionHas('error');
        $this->submitForm($page, route('admin.fees.scholarships.remove', [$merit, Student::first()]))->assertSessionHas('success');
        $this->get($page)->assertSee('Delete Scholarship');
        $this->delete(route('admin.fees.scholarships.destroy', $merit))->assertSessionHas('success');
        $this->assertSame(['Need'], Scholarship::pluck('name')->all());
    }

    public function test_several_scholarships_come_off_the_challan_together(): void
    {
        $this->signIn('admin');
        $student = Student::first();
        $student->update(['fee_discount_percent' => 10]);
        $this->give($merit = $this->scholarship('Merit', ['discount_percent' => 25]), '2027-01')->assertSessionHasNoErrors();
        $this->give($this->scholarship('Need', ['discount_amount' => 700]), '2027-01')->assertSessionHasNoErrors();

        $bill = $this->bill('2027-01');
        $this->assertEquals([5000, 2450, 2550, 'pending'], [$bill->amount, $bill->discount, $bill->net_amount, $bill->status]);
        foreach ([route('fees.invoice', $bill), route('fees.invoice.print', $bill)] as $page) {
            $this->get($page)->assertOk()->assertSeeInOrder(['Discount', '500.00', 'Merit', '1,250.00', 'Need', '700.00', '2,550.00']);
        }

        // Later changes leave the challan alone.
        $merit->update(['name' => 'Renamed', 'discount_percent' => 50]);
        $this->get(route('fees.invoice', $bill))->assertSee('Merit')->assertDontSee('Renamed');

        // Together they never take off more than the challan.
        $this->give($this->scholarship('Big', ['discount_amount' => 9000]), '2027-02');
        $covered = $this->bill('2027-02');
        $this->assertEquals([5000, 0, 'paid'], [$covered->discount, $covered->net_amount, $covered->status]);
        $this->assertEquals([500, 2500, 700, 1300], array_column($covered->discount_lines, 'amount'));
    }

    public function test_a_scholarship_counts_only_in_its_months_and_while_active(): void
    {
        $this->signIn('admin');
        $merit = $this->scholarship('Merit', ['discount_percent' => 50]);
        $this->give($merit, '2027-03', '2027-02')->assertSessionHasErrors('until');
        $this->give($merit, '2027-02', '2027-03')->assertSessionHasNoErrors();
        $this->get(route('fees.student', Student::first()))->assertSee('From Feb 2027 until Mar 2027');

        $this->assertEquals(0, $this->bill('2027-01')->discount);
        $this->assertEquals(2500, $this->bill('2027-02')->discount);
        $this->assertEquals(2500, $this->bill('2027-03')->discount);
        $this->assertEquals(0, $this->bill('2027-04')->discount);

        // Giving it again changes the months instead of doubling it.
        $this->give($merit, '2027-02')->assertSessionHasNoErrors();
        $this->assertEquals(2500, $this->bill('2027-05')->discount);

        $this->submitForm(route('admin.fees.scholarships.show', $merit), route('admin.fees.scholarships.update', $merit))->assertSessionHasNoErrors();
        $this->put(route('admin.fees.scholarships.update', $merit), ['name' => 'Merit', 'kind' => 'percent', 'value' => 50]);
        $this->assertFalse($merit->fresh()->is_active);
        $this->assertEquals(0, $this->bill('2027-06')->discount);
    }

    public function test_unpaid_challans_follow_a_new_arrangement_or_scholarship(): void
    {
        $this->travelTo('2027-02-10');
        $this->signIn('admin');
        $student   = Student::first();
        $transport = FeeType::where('name', 'Transport Fee')->sole();
        $arrange   = fn (array $input) => $this->submitForm(route('fees.student', $student), route('admin.fees.arrangement', $student), $input)->assertSessionHasNoErrors();
        $january   = $this->bill('2027-01');
        $february  = $this->bill('2027-02');
        $march     = $this->bill('2027-03');
        $march->payments()->create(['amount' => 100, 'status' => 'success', 'paid_at' => now()]);
        $february->update(['late_fine' => 50, 'net_amount' => 5050]);
        $net       = fn () => array_map(fn (Invoice $bill) => (float) $bill->fresh()->net_amount, [$january, $february, $march]);

        // From this month on, but never a challan with a payment.
        $arrange(['fee_discount_percent' => 10, 'optional_fee_ids' => [$transport->id]])
            ->assertSessionHas('success', 'Fee arrangement saved. 1 unpaid bill(s) changed, and new ones will follow it. 1 unpaid bill(s) already had a payment, so they stay the same. 1 unpaid bill(s) are for months before February 2027. Pick an earlier month to change them too.');
        $this->assertSame([5000.0, 6350.0, 5000.0], $net());
        $this->assertSame(['Tuition Fee', 'Transport Fee'], $february->items()->pluck('name')->all());

        // Saving again changes nothing, and an empty month leaves every challan alone.
        $arrange([])->assertSessionHas('success', fn ($text) => str_contains($text, ' 0 unpaid bill(s) changed'));
        $arrange(['fee_discount_percent' => 0, 'optional_fee_ids' => [], 'update_from' => '']);
        $this->assertSame([5000.0, 6350.0, 5000.0], $net());

        // A yearly fee is not put on a month's challan.
        $transport->update(['frequency' => 'annually']);
        $arrange(['optional_fee_ids' => [$transport->id], 'update_from' => '2027-01']);
        $this->assertSame([5000.0, 7050.0, 5000.0], $net());
        $this->post(route('admin.fees.arrangement', $student), ['_method' => 'PUT', 'update_from' => '2027-01']);
        $this->assertSame([5000.0, 5050.0, 5000.0], $net());

        // A scholarship changes the unpaid challans of its months, and giving it again moves it.
        $this->give($full = $this->scholarship('Full', ['discount_percent' => 100]), '2027-01', '2027-01')
            ->assertSessionHas('success', 'Full given to 1 student(s). 1 unpaid bill(s) changed, and new ones will follow it. 1 unpaid bill(s) already had a payment, so they stay the same.');
        $this->assertSame([[0.0, 5050.0, 5000.0], 'paid'], [$net(), $january->fresh()->status]);
        $this->give($full, '2027-02');
        $this->assertSame([[5000.0, 0.0, 5000.0], 'pending', 'paid'], [$net(), $january->fresh()->status, $february->fresh()->status]);

        // Unticked, it is for new challans only.
        $this->post(route('admin.fees.scholarships.give'), ['scholarship_id' => $full->id, 'student_ids' => [$student->id], 'from' => '2027-01'])
            ->assertSessionHas('success', 'Full given to 1 student(s). It applies to new challans only.');
        $this->assertSame([5000.0, 0.0, 5000.0], $net());
    }

    private function byHand(array $input = []): Invoice
    {
        $this->submitForm(route('admin.fees.invoice.create'), route('admin.fees.invoice.store'), $input + [
            'student_ids' => [Student::first()->id], 'fee_type_id' => FeeType::first()->id, 'amount' => 4000, 'due_date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        return Invoice::latest('id')->first();
    }

    public function test_invoices_made_by_hand_follow_the_arrangement_and_scholarships(): void
    {
        $this->travelTo('2027-02-10');
        $this->signIn('admin');
        $student = Student::first();
        $net     = fn (Invoice $bill) => (float) $bill->fresh()->net_amount;

        // Made before the arrangement, one with a typed discount that has to stay.
        $typed   = $this->byHand(['discount' => 200]);
        $once    = FeeType::create(['institution_id' => $student->institution_id, 'name' => 'Admission', 'frequency' => 'once']);
        $joining = $this->byHand(['fee_type_id' => $once->id]);
        $this->submitForm(route('fees.student', $student), route('admin.fees.arrangement', $student), ['fee_discount_percent' => 10])
            ->assertSessionHas('success', fn ($text) => str_contains($text, '1 unpaid bill(s) changed') && str_contains($text, 'one time fee'));
        $this->assertSame([3400.0, 4000.0], [$net($typed), $net($joining)]);

        // A fixed scholarship counts once in a month, however many bills there are.
        $this->give($this->scholarship('Need', ['discount_amount' => 1000]), '2027-02')->assertSessionHasNoErrors();
        $this->assertSame(2400.0, $net($typed));
        $second = $this->byHand();
        $this->assertSame(3600.0, $net($second));
        $this->assertEquals(500, $this->bill('2027-02')->discount);
        $this->assertSame(2600.0, $net($this->byHand(['due_date' => '2027-03-10'])));

        // Saving again changes nothing, and the typed discount is still there.
        $this->submitForm(route('fees.student', $student), route('admin.fees.arrangement', $student))
            ->assertSessionHas('success', fn ($text) => str_contains($text, ' 0 unpaid bill(s) changed'));
        $this->assertSame([2400.0, 3600.0], [$net($typed), $net($second)]);

        // Unticked, the bill never follows them.
        $this->post(route('admin.fees.invoice.store'), ['student_ids' => [$student->id], 'fee_type_id' => FeeType::first()->id, 'amount' => 4000, 'discount' => 100, 'due_date' => '2027-02-20']);
        $plain = Invoice::latest('id')->first();
        $this->submitForm(route('fees.student', $student), route('admin.fees.arrangement', $student), ['fee_discount_percent' => 50]);
        $this->assertSame([3900.0, 2000.0], [$net($plain), $net($second)]);
        $this->get(route('fees.invoice', $plain))->assertSeeInOrder(['Discount', '100.00', '3,900.00']);
    }

    public function test_the_fee_page_shows_the_next_challan_or_why_there_is_none(): void
    {
        $this->signIn('admin');
        $student = Student::first();
        $student->update(['fee_discount_percent' => 10]);
        $page = route('fees.student', $student);
        $this->get($page)->assertSeeInOrder(['Monthly Challan as Saved Now', 'Tuition Fee', '5,000.00', 'Discount', '500.00', '4,500.00']);
        ClassFee::query()->delete();
        $this->get($page)->assertSee('has no monthly fee yet');
        $student->update(['grade_level_id' => null]);
        $this->get($page)->assertSee('has no class, so no monthly challan can be made');
        $this->submitForm(route('admin.fees.challans'), route('admin.fees.challans.store'), ['month' => '2027-02'])
            ->assertSessionHas('error', fn ($text) => str_contains($text, 'they have no class'));

        $this->signIn('parent');
        $this->get(route('fees.index'))->assertOk()->assertDontSee('Monthly Challan as Saved Now');
    }

    public function test_only_the_fee_office_of_the_school_and_campus_manages_them(): void
    {
        $student = Student::first();
        $merit   = $this->scholarship('Merit', ['discount_percent' => 50]);
        $merit->students()->attach($student, ['awarded_date' => '2027-01-01']);
        $input   = ['scholarship_id' => $merit->id, 'student_ids' => [$student->id], 'from' => '2027-01'];

        foreach (['parent', 'student', 'teacher'] as $role) {
            $this->signIn($role);
            $this->post(route('admin.fees.scholarships.store'), ['name' => 'Mine', 'kind' => 'percent', 'value' => 100])->assertForbidden();
            $this->post(route('admin.fees.scholarships.give'), $input)->assertForbidden();
        }
        $this->signIn('parent');
        $this->get(route('fees.index'))->assertOk()->assertSee('Merit')->assertDontSee('Give Scholarship')->assertDontSee('Remove');

        // Another school's scholarship cannot be opened or given.
        $admin  = $this->signIn('admin');
        $theirs = $this->scholarship('Theirs', ['institution_id' => Institution::create(['name' => 'Other', 'code' => 'OTH'])->id, 'discount_percent' => 5]);
        $this->get(route('admin.fees.scholarships.show', $theirs))->assertForbidden();
        $this->delete(route('admin.fees.scholarships.destroy', $theirs))->assertForbidden();
        $this->post(route('admin.fees.scholarships.give'), ['scholarship_id' => $theirs->id] + $input)->assertSessionHasErrors('scholarship_id');

        // Someone who sees one campus uses the school's list, for that campus's students only.
        $admin->update(['campus_id' => Campus::create(['institution_id' => $admin->institution_id, 'name' => 'Gulshan'])->id]);
        $this->get(route('admin.fees.scholarships'))->assertOk()->assertSee('Merit')->assertDontSee('Add Scholarship');
        $this->get(route('admin.fees.scholarships.show', $merit))->assertOk()->assertDontSee($student->name)->assertDontSee('Edit Scholarship');
        $this->put(route('admin.fees.scholarships.update', $merit), ['name' => 'X', 'kind' => 'percent', 'value' => 1])->assertForbidden();
        $this->post(route('admin.fees.scholarships.give'), $input)->assertSessionHasErrors('student_ids.0');
        $this->delete(route('admin.fees.scholarships.remove', [$merit, $student]))->assertForbidden();
        $this->assertSame(1, $merit->students()->count());
    }
}
