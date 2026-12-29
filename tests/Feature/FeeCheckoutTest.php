<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use Tests\SchoolTestCase;

/** The fee counter, the stamp on paid bills, and payments shown month by month. */
class FeeCheckoutTest extends SchoolTestCase
{
    private function bill(string $month, array $data = []): Invoice
    {
        $student = Student::first();

        return Invoice::create($data + ['institution_id' => $student->institution_id, 'student_id' => $student->id, 'billing_month' => "{$month}-01",
            'amount' => 1000, 'net_amount' => 1000, 'due_date' => today()->addWeek()]);
    }

    private function checkout(array $invoices, array $input)
    {
        $student = Student::first();
        // The page after a payment shows its result, so open it once to get back to the form.
        $this->get(route('admin.fee-checkout', ['student' => $student->id]));

        return $this->submitForm(route('admin.fee-checkout', ['student' => $student->id]), route('admin.fees.group-payment.store', $student),
            ['invoice_ids' => collect($invoices)->pluck('id')->all()] + $input);
    }

    public function test_a_cashier_finds_a_student_and_checks_out(): void
    {
        $this->signIn('admin');
        $student = Student::first();
        $page    = route('admin.fee-checkout', ['student' => $student->id]);
        [$january, $february, $march] = [$this->bill('2026-01'), $this->bill('2026-02'), $this->bill('2026-03')];

        $this->get(route('admin.fee-checkout', ['search' => $student->student_id]))->assertOk()->assertSee($student->user->name)->assertSee('Rs. 3,000.00');
        $this->get(route('admin.fee-checkout', ['search' => 'nobody at all']))->assertOk()->assertSee('No student found.');
        $this->get(route('admin.fee-checkout', ['search' => $february->invoice_number]))->assertRedirect($page);

        $this->checkout([$january, $february], ['amount' => 2000, 'tendered' => 1500])->assertSessionHasErrors('tendered');
        $this->assertSame(0, Payment::count());

        $this->checkout([$january, $february], ['amount' => 2000, 'tendered' => 5000])->assertSessionHasNoErrors()->assertRedirect($page);
        $this->get($page)->assertSeeInOrder(['Payment complete', 'January 2026 Fees', 'February 2026 Fees', 'Rs. 2,000.00', 'Change to give back', 'Rs. 3,000.00', 'Still due: Rs. 1,000.00']);
        // The result shows once, then the counter is ready again.
        $this->get($page)->assertDontSee('Payment complete')->assertSee('March 2026 Fees')->assertDontSee('January 2026 Fees');

        // Cash given is ignored for other methods.
        $this->checkout([$march], ['amount' => 1000, 'method' => 'bank_transfer', 'tendered' => 5])->assertSessionHasNoErrors()->assertSessionMissing('change');
        $this->get($page);
        $this->get($page)->assertSee('Nothing to pay.');
    }

    public function test_only_the_fee_office_of_the_campus_opens_the_checkout(): void
    {
        $page = route('admin.fee-checkout', ['student' => Student::first()->id]);
        $bill = $this->bill('2026-01');
        foreach (['parent', 'student', 'teacher'] as $role) {
            $this->signIn($role);
            $this->get($page)->assertForbidden();
        }

        $admin = $this->signIn('admin');
        $admin->update(['campus_id' => Campus::create(['institution_id' => $admin->institution_id, 'name' => 'Gulshan'])->id]);
        $this->get($page)->assertForbidden();
        foreach ([Student::first()->student_id, $bill->invoice_number] as $search) {
            $this->get(route('admin.fee-checkout', compact('search')))->assertOk()->assertSee('No student found.');
        }
    }

    public function test_paid_bills_are_stamped(): void
    {
        $this->signIn('admin');
        [$cash, $bank, $mixed, $part] = [$this->bill('2026-01'), $this->bill('2026-02'), $this->bill('2026-03'), $this->bill('2026-04')];
        $this->checkout([$cash], ['amount' => 1000]);
        $this->checkout([$bank], ['amount' => 1000, 'method' => 'bank_transfer']);
        $this->checkout([$mixed], ['amount' => 400]);
        $this->checkout([$mixed], ['amount' => 600, 'method' => 'cheque']);
        $this->checkout([$part], ['amount' => 400]);
        // Nothing to pay from the start, such as a full scholarship.
        $free = $this->bill('2026-05', ['net_amount' => 0, 'status' => 'paid']);

        foreach ([[$cash, 'CASH'], [$bank, 'PAID'], [$mixed, 'PAID'], [$free, 'PAID'], [$part, null]] as [$invoice, $stamp]) {
            $this->assertSame($stamp, $invoice->fresh()->stamp());
            foreach (['fees.invoice', 'fees.invoice.print'] as $page) {
                $html = $this->get(route($page, $invoice))->assertOk()->getContent();
                foreach (['CASH', 'PAID'] as $word) {
                    $this->assertSame($word === $stamp, str_contains($html, ">{$word}</span>"), "{$word} on {$page}");
                }
            }
        }

        $receipt = fn (Invoice $invoice) => $this->get(route('fees.receipt', $invoice->payments()->first()))->assertOk();
        $receipt($cash)->assertSee('>CASH</span>', false);
        $receipt($bank)->assertSee('>PAID</span>', false);
        $receipt($part)->assertDontSee('>CASH</span>', false)->assertDontSee('>PAID</span>', false);
    }

    public function test_one_payment_for_two_months_shows_under_each_month(): void
    {
        $this->signIn('admin');
        [$january, $february] = [$this->bill('2026-01'), $this->bill('2026-02')];
        $this->bill('2026-03');
        // Made by hand, so it counts towards the month it is due.
        $this->bill('2026-02', ['billing_month' => null, 'fee_type_id' => FeeType::first()->id, 'due_date' => '2026-02-20', 'net_amount' => 300]);
        $this->checkout([$january], ['amount' => 700, 'transaction_id' => 'SLIP-1', 'method' => 'bank_transfer'])->assertSessionHasNoErrors();
        $third = Invoice::whereNull('billing_month')->first();
        $this->checkout([$january, $february, $third], ['amount' => 1600, 'transaction_id' => 'SLIP-9', 'method' => 'bank_transfer'])->assertSessionHasNoErrors();

        $this->signIn('parent');
        $this->get(route('fees.index'))->assertOk()->assertSeeInOrder(['Payments by Month', 'March 2026', 'No payments for this month.',
            'February 2026', 'Billed Rs. 1,300.00', 'Paid Rs. 1,300.00', 'January 2026', 'Paid Rs. 1,000.00', 'SLIP-1', 'Rs. 700.00', 'SLIP-9', 'Rs. 300.00']);
    }
}
