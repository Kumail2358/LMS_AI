<?php

namespace Tests\Feature;

use App\Models\FeeType;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\SchoolTestCase;

/** Messages are written here the way EZBILL's published format describes them. No real partner is called. */
class OnlinePaymentTest extends SchoolTestCase
{
    private const SECRET = 'a-long-signing-secret';

    private Institution $school;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-20 09:00'));
        $this->school = $this->user('admin')->institution;
        $this->school->forceFill(['onebill_prefix' => '1001450024', 'onebill_secret' => self::SECRET, 'late_fine_type' => 'none'])->save();
    }

    private function invoice(float $amount = 4250.50, string $due = '2026-12-31', array $data = []): Invoice
    {
        $student = Student::first();

        return Invoice::create($data + ['institution_id' => $student->institution_id, 'student_id' => $student->id, 'fee_type_id' => FeeType::first()->id,
            'amount' => $amount, 'net_amount' => $amount, 'due_date' => $due])->fresh();
    }

    private function send(string $what, array $body, ?string $secret = self::SECRET, ?int $time = null, ?Institution $school = null): TestResponse
    {
        auth()->logout();
        $time ??= now()->timestamp;
        $json = json_encode($body);

        return $this->call('POST', '/api/1bill/' . ($school ?? $this->school)->id . "/{$what}", [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_EZBILL_TIMESTAMP' => (string) $time, 'HTTP_X_EZBILL_SIGNATURE' => 'v1=' . hash_hmac('sha256', "{$time}.{$json}", (string) $secret),
        ], $json);
    }

    private function ask(string $reference): TestResponse
    {
        return $this->send('bill-inquiry', ['bank_mnemonic' => 'ABCD', 'consumer_number' => $reference, 'reserved' => ''])->assertOk();
    }

    private function pay(string $reference, int $paisa, array $data = []): TestResponse
    {
        return $this->send('bill-payment', $data + ['event' => 'bill.payment', 'consumer_number' => $reference, 'tran_auth_id' => '482915', 'amount_minor' => $paisa, 'paid_minor' => $paisa + 3500,
            'onebill_charge_minor' => 3500, 'tran_date' => '20261220', 'tran_time' => '084207', 'bank_mnemonic' => 'ABCD', 'reserved' => '', 'correlation_id' => '7f20c4e9']);
    }

    public function test_a_parent_looks_up_a_challan_pays_it_and_it_is_marked_paid(): void
    {
        $invoice   = $this->invoice(data: ['billing_month' => '2026-12-01']);
        $reference = Invoice::referenceFor($invoice->id);
        $invoice->student->user->update(['name' => 'Hamza Raza Ali']);

        $this->ask($reference)->assertExactJson(['response_code' => '00', 'consumer_name' => 'Hamza A.', 'bill_status' => 'U', 'due_date' => '2026-12-31',
            'amount_within_due_date' => 425050, 'amount_after_due_date' => 425050, 'billing_month' => '2026-12', 'reserved' => '']);

        $this->pay($reference, 425050)->assertOk();
        $this->pay($reference, 425050)->assertOk(); // the same report again
        $payment = $invoice->payments()->sole();
        $this->assertSame(['paid', 4250.5, '1BILL', '2026-12-20 08:42:07'], [$invoice->fresh()->status, (float) $payment->amount, $payment->method_label, $payment->paid_at->toDateTimeString()]);
        $this->assertSame('matched', OnlinePayment::sole()->status);

        $this->ask($reference)->assertJson(['response_code' => '00', 'bill_status' => 'P', 'date_paid' => '2026-12-20', 'amount_paid' => 425050]);
        $this->signIn('parent');
        $this->get(route('fees.receipt', $payment))->assertOk()->assertSee('1BILL');
    }

    public function test_only_signed_and_recent_messages_are_accepted(): void
    {
        $reference = Invoice::referenceFor($this->invoice()->id);
        $body      = ['consumer_number' => $reference, 'tran_auth_id' => '1', 'amount_minor' => 100, 'tran_date' => '20261220', 'tran_time' => '084207'];

        foreach (['bill-inquiry', 'bill-payment'] as $what) {
            $this->postJson("/api/1bill/{$this->school->id}/{$what}", $body)->assertUnauthorized();
            $this->send($what, $body, 'wrong-secret')->assertUnauthorized();
            $this->send($what, $body, time: now()->timestamp - 301)->assertUnauthorized();
        }
        $this->send('bill-payment', ['tran_date' => 'soon'] + $body)->assertUnprocessable();

        // A school without 1BILL has no secret, so an empty one must not open it.
        $other = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $this->send('bill-payment', $body, '', school: $other)->assertNotFound();
        $this->assertSame([0, 0], [OnlinePayment::count(), Payment::count() - Payment::where('gateway', '!=', '1bill')->count()]);
    }

    public function test_numbers_that_cannot_be_paid(): void
    {
        $invoice   = $this->invoice();
        $reference = Invoice::referenceFor($invoice->id);
        $this->assertSame($invoice->id, Invoice::idFromReference($reference));
        for ($position = 0; $position < 10; $position++) {
            $typo = substr_replace($reference, (string) (((int) $reference[$position] + 1) % 10), $position, 1);
            $this->assertNull(Invoice::idFromReference($typo));
        }
        $this->ask('')->assertExactJson(['response_code' => '01']);
        $this->ask(Invoice::referenceFor(999999))->assertExactJson(['response_code' => '01']);
        $this->ask(Invoice::referenceFor($this->invoice(data: ['status' => 'waived'])->id))->assertExactJson(['response_code' => '02']);

        // Another school's challan is not found through this school's address.
        $other = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $other->forceFill(['onebill_prefix' => '1001450025', 'onebill_secret' => 'another-long-secret'])->save();
        $this->send('bill-inquiry', ['consumer_number' => $reference], 'another-long-secret', school: $other)->assertExactJson(['response_code' => '01']);
        $this->send('bill-inquiry', ['consumer_number' => $reference], school: $other)->assertUnauthorized();
    }

    public function test_the_late_fine_is_asked_for_and_judged_by_the_day_of_payment(): void
    {
        $this->school->forceFill(['late_fine_type' => 'per_day', 'late_fine_amount' => 50, 'late_fine_grace_days' => 0, 'late_fine_from' => '2026-12-01'])->save();
        $invoice   = $this->invoice(1000, '2026-12-18');
        $reference = Invoice::referenceFor($invoice->id);
        $this->ask($reference)->assertJson(['amount_within_due_date' => 110000, 'amount_after_due_date' => 110000]);

        $this->travelTo(Carbon::parse('2026-12-23 09:00'));
        $this->pay($reference, 110000)->assertOk(); // paid on the 20th, reported three days later
        $this->assertSame(['paid', 1100.0], [$invoice->fresh()->status, (float) $invoice->fresh()->net_amount]);
    }

    public function test_money_that_does_not_fit_is_kept_for_the_office(): void
    {
        $invoice   = $this->invoice(1000);
        $reference = Invoice::referenceFor($invoice->id);
        $this->pay($reference, 40000, ['tran_auth_id' => '1'])->assertOk();
        $this->assertSame('partial', $invoice->fresh()->status);
        $this->ask($reference)->assertJson(['amount_within_due_date' => 60000]);
        $this->pay($reference, 70000, ['tran_auth_id' => '2'])->assertOk();
        $this->pay($reference, 60000, ['tran_auth_id' => '3'])->assertOk();
        $this->pay('0000000000', 5000, ['tran_auth_id' => '4'])->assertOk();
        $this->pay($reference, 5000, ['tran_auth_id' => '5', 'sandbox' => true])->assertOk();

        $this->assertSame(['paid', 1000.0], [$invoice->fresh()->status, $invoice->fresh()->amountPaid()]);
        $this->assertSame([['matched', null], ['review', 'Rs. 100.00 more than the challan needed.'], ['review', 'This challan had nothing left to pay.'], ['review', 'No challan has this number.'], ['test', null]],
            OnlinePayment::orderBy('id')->get()->map(fn ($p) => [$p->status, $p->problem])->all());

        $this->signIn('admin');
        $page   = route('admin.fees.online');
        $report = OnlinePayment::where('bank_reference', '2')->sole();
        $this->get($page)->assertOk()->assertSee('3 payment(s) need a look');
        $this->submitForm($page, route('admin.fees.online.handle', $report), ['note' => 'Gave back Rs. 100'])->assertSessionHas('success');
        $this->post(route('admin.fees.online.handle', $report), ['note' => 'Again'])->assertSessionHas('error');
        $this->get($page)->assertSee('Gave back Rs. 100')->assertSee('2 payment(s) need a look');

        $this->signIn('teacher');
        $this->get($page)->assertForbidden();
        $this->post(route('admin.fees.online.handle', $report), ['note' => 'x'])->assertForbidden();
    }

    public function test_the_school_connects_and_challans_show_the_number(): void
    {
        $this->school->forceFill(['onebill_prefix' => null, 'onebill_secret' => null])->save();
        $invoice = $this->invoice();
        $page    = route('admin.fees.online');
        $save    = route('admin.fees.online.settings');

        $this->signIn('admin');
        $this->get(route('fees.invoice.print', $invoice))->assertOk()->assertDontSee('1BILL');
        $this->submitForm($page, $save, ['onebill_prefix' => '12345', 'onebill_secret' => self::SECRET])->assertSessionHasErrors('onebill_prefix');
        $this->submitForm($page, $save, ['onebill_prefix' => '1001450024'])->assertSessionHasErrors('onebill_secret');
        session()->forget(['errors', '_old_input']);
        $this->submitForm($page, $save, ['onebill_prefix' => '1001450024', 'onebill_secret' => self::SECRET])->assertSessionHasNoErrors();
        $this->assertNotSame(self::SECRET, DB::table('institutions')->where('id', $this->school->id)->value('onebill_secret'));
        $this->get($page)->assertOk()->assertDontSee(self::SECRET)->assertSee("/api/1bill/{$this->school->id}");

        $this->signIn('admin'); // reads the school again
        $this->submitForm($page, $save, ['onebill_prefix' => '1001450029'])->assertSessionHasNoErrors();
        $this->assertSame(self::SECRET, $this->school->fresh()->onebill_secret);
        $number = '1001450029' . Invoice::referenceFor($invoice->id);
        $this->get(route('fees.invoice.print', $invoice))->assertOk()->assertSee($number);
        $this->signIn('parent');
        $this->get(route('fees.invoice', $invoice))->assertOk()->assertSee($number);
        $this->put($save, ['onebill_prefix' => ''])->assertForbidden();

        $this->signIn('admin');
        $this->submitForm($page, $save, ['onebill_prefix' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->school->fresh()->onebill_secret);
    }
}
