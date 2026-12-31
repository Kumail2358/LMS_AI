<?php

namespace Tests\Feature;

use App\Models\BookReceipt;
use App\Models\Campus;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\DailyAttendance;
use App\Models\DiaryEntry;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\OfflineCounter;
use App\Models\OfflinePayment;
use App\Models\Payment;
use App\Models\Student;
use Illuminate\Support\Str;
use Tests\SchoolTestCase;

/** What a device gets to work without internet, and what happens to the work it sends later. */
class OfflineWorkTest extends SchoolTestCase
{
    private string $device = '0f8fad5b-d9cb-469f-a165-70867728950e';

    private function pack(): array
    {
        return $this->getJson('/offline/pack?device=' . $this->device)->assertOk()->json();
    }

    private function bill(string $month, array $data = []): Invoice
    {
        $student = Student::first();

        return Invoice::create($data + ['institution_id' => $student->institution_id, 'student_id' => $student->id, 'billing_month' => "{$month}-01",
            'amount' => 1000, 'net_amount' => 1000, 'due_date' => today()->addMonth()]);
    }

    private function counter(): OfflineCounter
    {
        $this->postJson('/offline/counter', ['device' => $this->device, 'campus_id' => Student::first()->campus_id, 'name' => 'Front desk'])->assertOk();

        return OfflineCounter::where('device', $this->device)->firstOrFail();
    }

    private function payment(OfflineCounter $counter, int $number, array $invoices, float $amount, array $more = []): array
    {
        return $more + ['uuid' => (string) Str::uuid(), 'counter_id' => $counter->id, 'number' => $number, 'student_id' => Student::first()->id, 'student' => 'Hamza',
            'invoice_ids' => collect($invoices)->pluck('id')->all(), 'bills' => ['Fees'], 'amount' => $amount, 'method' => 'cash', 'reference' => null,
            'book_number' => null, 'taken_at' => today()->toDateString(), 'cancelled' => null];
    }

    public function test_each_person_gets_only_their_own_work(): void
    {
        $this->getJson('/offline/pack?device=' . $this->device)->assertUnauthorized();

        $this->signIn('teacher');
        $pack = $this->pack();
        $this->assertNotEmpty($pack['courses']);
        $this->assertFalse($pack['may_choose_counter']);
        $this->postJson('/offline/counter', ['device' => $this->device, 'campus_id' => 1, 'name' => 'Mine'])->assertForbidden();

        foreach (['student', 'parent'] as $role) {
            $this->signIn($role);
            $pack = $this->pack();
            $this->assertSame([[], [], [], null], [$pack['sections'], $pack['courses'], $pack['papers'], $pack['counter']]);
        }
        $this->getJson('/offline/status')->assertOk()->assertJson(['user_id' => $this->user('parent')->id]);
    }

    public function test_every_page_that_is_kept_opens_without_a_redirect(): void
    {
        foreach (['admin', 'teacher', 'student', 'parent'] as $role) {
            $this->signIn($role);
            foreach ($this->pack()['pages'] as $page) {
                $this->get($page['url'])->assertOk();
            }
            $this->get('/offline')->assertOk();
        }
    }

    public function test_a_register_written_offline_is_saved_once_and_never_over_newer_work(): void
    {
        $this->signIn('admin');
        $section = collect($this->pack()['sections'])->first(fn ($section) => count($section['students']) > 0);
        $id      = $section['students'][0]['id'];
        $url     = "/offline/registers/{$section['id']}";
        $data    = ['date' => today()->toDateString(), 'status' => [$id => 'absent'], 'remarks' => [$id => 'Fever'], 'seen' => $section['seen']];

        // The answer to the first can get lost, so the same is sent again.
        $this->postJson($url, $data)->assertOk()->assertJson(['saved' => true]);
        $this->postJson($url, $data)->assertOk()->assertJson(['saved' => true]);
        $this->assertSame(1, DailyAttendance::where('student_id', $id)->whereDate('date', today())->count());

        $late = ['status' => [$id => 'late']] + $data;
        $this->postJson($url, $late)->assertOk()->assertJson(['saved' => false])->assertSee('Already saved by');
        $this->assertSame('absent', DailyAttendance::where('student_id', $id)->whereDate('date', today())->value('status'));
        $this->postJson($url, $late + ['replace' => true])->assertJson(['saved' => true]);
        $this->assertSame('late', DailyAttendance::where('student_id', $id)->whereDate('date', today())->value('status'));

        // A new copy knows what is there now.
        $seen = collect($this->pack()['sections'])->firstWhere('id', $section['id'])['seen'];
        $this->postJson($url, ['seen' => $seen] + $data)->assertJson(['saved' => true]);

        $this->postJson($url, ['date' => today()->addDay()->toDateString()] + $data)->assertUnprocessable();
        $this->signIn('student');
        $this->postJson($url, $data)->assertForbidden();
    }

    public function test_a_diary_written_offline_is_saved(): void
    {
        $this->signIn('teacher');
        $course = $this->pack()['courses'][0];
        $data   = ['date' => today()->toDateString(), 'classwork' => 'Fractions', 'homework' => null, 'seen' => $course['seen']];
        $this->postJson("/offline/diary/{$course['id']}", $data)->assertOk()->assertJson(['saved' => true]);
        $this->postJson("/offline/diary/{$course['id']}", $data)->assertJson(['saved' => true]);
        $this->assertSame('Fractions', DiaryEntry::where('course_id', $course['id'])->whereDate('date', today())->value('classwork'));
        $this->postJson("/offline/diary/{$course['id']}", ['classwork' => 'Decimals'] + $data)->assertJson(['saved' => false]);

        $this->signIn('admin');
        $this->postJson("/offline/diary/{$course['id']}", $data)->assertForbidden();
    }

    public function test_marks_entered_offline_leave_students_the_device_did_not_know(): void
    {
        $teacher = $this->signIn('teacher');
        $course  = Course::where('teacher_id', $teacher->teacher->id)->whereHas('semester', fn ($q) => $q->where('is_current', true))->whereHas('enrollments')->with('classSection')->firstOrFail();
        $exam    = Exam::create(['institution_id' => $teacher->institution_id, 'academic_year_id' => $course->classSection->academic_year_id, 'name' => 'First Term']);
        $paper   = $exam->papers()->create(['grade_level_id' => $course->classSection->grade_level_id, 'subject_id' => $course->subject_id, 'total_marks' => 50, 'pass_marks' => 20]);

        $row = collect($this->pack()['papers'])->firstWhere('id', $paper->id);
        $id  = $row['students'][0]['id'];
        $url = "/offline/marks/{$paper->id}/{$row['section_id']}";
        $this->postJson($url, ['marks' => [$id => 60], 'absent' => [], 'listed' => [$id], 'seen' => ''])->assertUnprocessable();
        $data = ['marks' => [$id => 41.5], 'absent' => [], 'listed' => [$id], 'seen' => $row['seen']];
        $this->postJson($url, $data)->assertOk()->assertJson(['saved' => true]);
        $this->postJson($url, $data)->assertJson(['saved' => true]);

        // The list on this device is older than the student who has a mark now.
        $this->postJson($url, ['marks' => [], 'absent' => [], 'listed' => [999999], 'seen' => '', 'replace' => true])->assertJson(['saved' => true]);
        $this->assertSame(41.5, ExamMark::where('exam_paper_id', $paper->id)->where('student_id', $id)->first()->marks);

        $exam->update(['results_published_at' => now()]);
        $this->postJson($url, $data)->assertForbidden();
        $this->assertEmpty($this->pack()['papers']);
    }

    public function test_a_campus_has_one_offline_fee_computer(): void
    {
        $this->signIn('admin');
        $first = $this->counter();
        $this->assertSame('Front desk', $this->pack()['counter']['name']);

        $other = ['device' => (string) Str::uuid(), 'campus_id' => $first->campus_id, 'name' => 'Back office'];
        $this->postJson('/offline/counter', $other)->assertUnprocessable()->assertSee('already takes fees offline');
        $this->postJson('/offline/counter', $other + ['replace' => true])->assertOk();
        $this->assertTrue($this->pack()['counter']['stopped']);
        $this->assertArrayNotHasKey('students', $this->pack()['counter']);

        // What the old computer took before is still accepted.
        $this->postJson('/offline/payments', $this->payment($first, 1, [$this->bill('2026-01')], 1000))->assertOk()->assertJson(['saved' => true, 'look' => null]);

        $this->get('/admin/fee-management/offline')->assertOk()->assertSee('Back office')->assertSee('OFF' . $first->id . '-0001');
        $this->delete('/admin/fee-management/offline/counters/' . OfflineCounter::active()->first()->id)->assertRedirect();
        $this->assertSame(0, OfflineCounter::active()->count());
    }

    public function test_dues_are_known_for_every_day_of_the_outage(): void
    {
        $this->signIn('admin');
        Institution::first()->update(['late_fine_type' => 'per_day', 'late_fine_amount' => 10, 'late_fine_grace_days' => 0, 'late_fine_max' => null, 'late_fine_from' => today()->subYear()]);
        $this->counter();
        $fined = $this->bill('2026-01', ['due_date' => today()->addDay()]);
        $plain = $this->bill('2026-02');

        $bills = collect(collect($this->pack()['counter']['students'])->firstWhere('id', Student::first()->id)['bills'])->keyBy('id');
        $this->assertEquals([1000, 1000, 1010, 1020, 1030, 1040, 1050, 1060], $bills[$fined->id]['due']);
        $this->assertEquals([1000], $bills[$plain->id]['due']);
        $this->assertEquals(0, $fined->fresh()->late_fine);
    }

    public function test_an_offline_payment_is_recorded_once_on_the_day_it_was_taken(): void
    {
        $this->signIn('admin');
        $counter = $this->counter();
        [$january, $february] = [$this->bill('2026-01'), $this->bill('2026-02')];
        $day     = today()->subDay();
        $data    = $this->payment($counter, 1, [$january, $february], 1500, ['book_number' => 512, 'taken_at' => $day->toDateString()]);

        $this->postJson('/offline/payments', $data)->assertOk()->assertJson(['saved' => true, 'look' => null]);
        $this->postJson('/offline/payments', $data)->assertOk()->assertJson(['saved' => true, 'look' => null]);

        $this->assertSame([1, 2], [OfflinePayment::count(), Payment::count()]);
        $this->assertSame(['paid', 'partial'], [$january->fresh()->status, $february->fresh()->status]);
        $payment = Payment::first();
        $this->assertSame("OFF{$counter->id}-0001", $payment->transaction_id);
        $this->assertTrue($payment->paid_at->isSameDay($day));
        $this->assertSame(512, $payment->bookReceipt->number);
        $this->get(route('fees.receipt', $payment))->assertOk()->assertSee("OFF{$counter->id}-0001");
        $this->assertSame([1, 513], [$this->pack()['counter']['last_number'], $this->pack()['counter']['next_book']]);
    }

    public function test_a_voucher_that_was_paid_meanwhile_does_not_lose_the_money(): void
    {
        $this->signIn('admin');
        $counter = $this->counter();
        $january = $this->bill('2026-01');
        $this->post(route('admin.fees.payment.store', $january), ['amount' => 1000, 'method' => 'bank_transfer', 'paid_at' => today()->toDateString()])->assertSessionHasNoErrors();

        $this->postJson('/offline/payments', $this->payment($counter, 1, [$january], 1000))->assertOk()->assertJson(['saved' => true])->assertSee('has just been paid');
        $payment = OfflinePayment::first();
        $this->assertSame(['review', 1, 1], [$payment->status, Payment::count(), $this->pack()['counter']['look']]);
        $page = route('admin.fees.offline', ['show' => 'look']);
        $this->get($page)->assertOk()->assertSee('1 payment(s) need a look');

        // Nothing is owed, so there is nowhere to put it yet.
        $this->submitForm($page, route('admin.fees.offline.apply', $payment))->assertSessionHasErrors('payment');
        $this->assertSame('review', $payment->fresh()->status);

        $february = $this->bill('2026-02', ['net_amount' => 1200]);
        $this->submitForm($page, route('admin.fees.offline.apply', $payment))->assertSessionHasNoErrors();
        $this->assertSame(['recorded', 'partial', 2], [$payment->fresh()->status, $february->fresh()->status, Payment::count()]);
        $this->post(route('admin.fees.offline.apply', $payment))->assertSessionHasErrors('payment');
        $this->assertSame(2, Payment::count());
        $this->get($page)->assertSee('Nothing needs a look.');
    }

    public function test_money_given_back_is_written_down(): void
    {
        $this->signIn('admin');
        $counter = $this->counter();
        $january = $this->bill('2026-01', ['status' => 'paid']);
        $this->postJson('/offline/payments', $this->payment($counter, 1, [$january], 1000))->assertOk();
        $payment = OfflinePayment::first();
        $this->submitForm(route('admin.fees.offline'), route('admin.fees.offline.handle', $payment), ['note' => 'Given back to the father'])->assertSessionHasNoErrors();
        $this->assertSame(['handled', 0], [$payment->fresh()->status, Payment::count()]);
        $this->get(route('admin.fees.offline'))->assertSee('Given back to the father');
    }

    public function test_a_used_book_number_and_a_cancelled_payment(): void
    {
        $this->signIn('admin');
        $counter = $this->counter();
        BookReceipt::create(['campus_id' => $counter->campus_id, 'number' => 512]);
        [$january, $february] = [$this->bill('2026-01'), $this->bill('2026-02')];

        $this->postJson('/offline/payments', $this->payment($counter, 1, [$january], 1000, ['book_number' => 512]))->assertOk()->assertSee('Book receipt 512 was already used');
        $this->assertSame(['paid', null], [$january->fresh()->status, Payment::first()->book_receipt_id]);
        $this->assertSame(1, OfflinePayment::needsLook()->count());
        $this->submitForm(route('admin.fees.offline'), route('admin.fees.offline.handle', OfflinePayment::first()), ['note' => 'Corrected'])->assertSessionHasNoErrors();
        $this->assertSame(['recorded', 0], [OfflinePayment::first()->status, OfflinePayment::needsLook()->count()]);

        $this->postJson('/offline/payments', $this->payment($counter, 2, [$february], 1000, ['cancelled' => 'Wrong child']))->assertOk()->assertJson(['look' => null]);
        $this->assertSame(['pending', 'cancelled'], [$february->fresh()->status, OfflinePayment::where('number', 2)->value('status')]);
        $this->get(route('admin.fees.offline'))->assertSee('Wrong child');

        // Another payment with a number that was used must not stop the money from arriving.
        $this->postJson('/offline/payments', $this->payment($counter, 2, [$february], 1000, ['taken_at' => today()->addDays(3)->toDateString()]))->assertOk()->assertSee('another payment has too');
        $this->assertSame('paid', $february->fresh()->status);
        $this->assertTrue(Payment::latest('id')->first()->paid_at->isToday());
    }

    public function test_the_offline_fee_computer_stays_inside_its_campus(): void
    {
        $admin   = $this->signIn('admin');
        $counter = $this->counter();
        $bill    = $this->bill('2026-01');
        $this->postJson('/offline/payments', $this->payment($counter, 1, [$bill], 1000));
        $gulshan = Campus::create(['institution_id' => $admin->institution_id, 'name' => 'Gulshan']);
        $admin->update(['campus_id' => $gulshan->id]);

        $this->assertNull($this->pack()['counter']);
        $this->postJson('/offline/counter', ['device' => $this->device, 'campus_id' => $counter->campus_id, 'name' => 'Desk'])->assertUnprocessable();
        $this->postJson('/offline/payments', $this->payment($counter, 2, [$bill], 1000))->assertForbidden();
        $this->post(route('admin.fees.offline.handle', OfflinePayment::first()), ['note' => 'x'])->assertForbidden();
        $this->get(route('admin.fees.offline'))->assertOk()->assertDontSee('-0001');

        foreach (['teacher', 'parent', 'student'] as $role) {
            $this->signIn($role);
            $this->postJson('/offline/payments', $this->payment($counter, 3, [$bill], 1000))->assertForbidden();
            $this->get(route('admin.fees.offline'))->assertForbidden();
        }
    }
}
