<?php

namespace Tests\Feature;

use App\Models\AttendanceDevice;
use App\Models\Campus;
use App\Models\Institution;
use App\Models\Role;
use App\Models\StaffAttendance;
use App\Models\StaffScan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\SchoolTestCase;

/** Sends what a ZKTeco device sends, as its push protocol describes it. No real device is used. */
class AttendanceDeviceTest extends SchoolTestCase
{
    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-18 07:00')); // a Wednesday
        $this->teacher = $this->user('teacher');
        $this->teacher->forceFill(['device_number' => '7'])->save();
        $this->teacher->institution->update(['staff_starts_at' => '08:00', 'staff_grace_minutes' => 5]);
        $this->device('ABC123');
    }

    private function device(string $serial, ?int $schoolId = null): AttendanceDevice
    {
        return AttendanceDevice::create(['institution_id' => $schoolId ?? $this->teacher->institution_id, 'name' => 'Gate', 'serial' => $serial]);
    }

    private function scan(array $scans, string $serial = 'ABC123', string $page = 'cdata', string $table = 'ATTLOG'): TestResponse
    {
        $lines = array_map(fn (array $scan) => "{$scan[0]}\t" . (strlen($scan[1]) === 5 ? "2026-11-18 {$scan[1]}:10" : $scan[1]) . "\t0\t1\t0\t0\t0", $scans);

        return $this->call('POST', "/iclock/{$page}?SN={$serial}&table={$table}&Stamp=812", [], [], [], ['CONTENT_TYPE' => 'text/plain'], implode("\n", $lines) . "\n");
    }

    private function day(string $date = '2026-11-18'): ?array
    {
        return StaffAttendance::where('user_id', $this->teacher->id)->whereDate('date', $date)->first()?->only(['status', 'arrived_at', 'left_at']);
    }

    private function mark(array $row): void
    {
        $this->signIn('admin');
        session()->forget('_old_input');
        $page = route('admin.staff-attendance');
        $this->submitForm($page, route('admin.staff-attendance.save'), collect($row)->mapWithKeys(fn ($value, $field) => ["staff[{$this->teacher->id}][{$field}]" => $value])->all())->assertSessionHasNoErrors();
    }

    public function test_the_device_connects_and_scans_fill_the_register(): void
    {
        $hello = $this->get('/iclock/cdata?SN=ABC123&options=all&pushver=2.4.1')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8')->getContent();
        $this->assertStringStartsWith("GET OPTION FROM: ABC123\nStamp=0\n", $hello);
        $this->assertStringContainsString("TimeZone=5\n", $hello);
        $this->get('/iclock/getrequest.aspx?SN=ABC123')->assertOk()->assertSee('OK');

        $this->travelTo(Carbon::parse('2026-11-18 15:00'));
        $this->assertSame("OK: 2\n", $this->scan([['0007', '07:58'], ['7', '08:01']])->assertOk()->getContent());
        $this->assertSame(['status' => 'present', 'arrived_at' => '07:58', 'left_at' => null], $this->day());
        $this->scan([['7', '11:00']]);
        $this->scan([['7', '14:05'], ['7', '07:58']], page: 'cdata.aspx');
        $this->assertSame(['status' => 'present', 'arrived_at' => '07:58', 'left_at' => '14:05'], $this->day());
        $this->assertSame(4, StaffScan::count());
        $this->assertStringContainsString("ATTLOGStamp=812\n", $this->get('/iclock/cdata?SN=ABC123&options=all')->getContent());

        $this->signIn('admin');
        $this->get(route('admin.staff-attendance'))->assertOk()->assertSee('Scans: 07:58, 08:01, 11:00, 14:05');
        $this->get(route('admin.staff-devices'))->assertOk()->assertSee('Connected');
    }

    public function test_late_early_and_offline_scans(): void
    {
        $this->travelTo(Carbon::parse('2026-11-20 10:00'));
        $this->scan([['7', '08:06'], ['7', '2026-11-19 08:05:59']])->assertOk();
        $this->assertSame(['late', 'present'], [$this->day()['status'], $this->day('2026-11-19')['status']]);

        // An earlier scan from a second device that was offline corrects the arrival.
        $this->device('SECOND');
        AttendanceDevice::where('serial', 'SECOND')->update(['created_at' => '2026-11-18 07:00']);
        $this->scan([['7', '07:55']], 'SECOND');
        $this->assertSame('present', $this->day()['status']);
    }

    public function test_bad_lines_old_history_and_a_wrong_clock(): void
    {
        $this->assertSame("OK: 4\n", $this->scan([['7', '2026-11-17 08:00:00'], ['7', 'nonsense'], ["7'", '08:00'], ['7', '2030-01-01 08:00:00']])->assertOk()->getContent());
        $this->assertSame([0, 0], [StaffScan::count(), StaffAttendance::where('user_id', $this->teacher->id)->whereDate('date', '>=', '2026-11-17')->count()]);
        $this->assertStringContainsString('Its clock is wrong', AttendanceDevice::sole()->problem);
        $this->travelTo(Carbon::parse('2026-11-18 09:00'));
        $this->scan([['7', '08:00']]);
        $this->assertNull(AttendanceDevice::sole()->problem);

        $this->assertSame("OK: 1\n", $this->scan([['FP PIN=7', 'TMP=secret']], table: 'OPERLOG')->getContent());
        $this->scan([['7', '08:30']], 'STRANGER')->assertNotFound();
        $this->get('/iclock/cdata?options=all')->assertNotFound();
        $this->assertSame(1, StaffScan::count());
    }

    public function test_what_the_office_decides_stays(): void
    {
        // Marked absent early, then came in.
        $this->mark([]);
        $this->assertSame('absent', $this->day()['status']);
        $this->travelTo(Carbon::parse('2026-11-18 09:00'));
        $this->scan([['7', '08:30']]);
        $this->assertSame(['status' => 'late', 'arrived_at' => '08:30', 'left_at' => null], $this->day());

        // Saving the page without touching the row does not freeze it.
        $this->mark([]);
        $this->travelTo(Carbon::parse('2026-11-18 13:00'));
        $this->scan([['7', '12:00']]);
        $this->assertSame('12:00', $this->day()['left_at']);

        // The office corrects the arrival. Leaving still follows the scans.
        $this->mark(['arrived_at' => '08:00']);
        $this->travelTo(Carbon::parse('2026-11-18 15:00'));
        $this->scan([['7', '14:00']]);
        $this->assertSame(['status' => 'present', 'arrived_at' => '08:00', 'left_at' => '14:00'], $this->day());

        // Marked absent after the scans, which arrive again with an older one that was missed.
        $this->mark(['status' => 'absent']);
        $this->scan([['7', '14:00'], ['7', '13:00']]);
        $this->assertSame(['status' => 'absent', 'arrived_at' => null, 'left_at' => null], $this->day());
    }

    public function test_numbers_are_given_to_staff_with_their_waiting_scans(): void
    {
        $this->travelTo(Carbon::parse('2026-11-18 15:00'));
        $this->scan([['55', '08:00'], ['55', '14:00']]);
        $admin = $this->signIn('admin');
        $page  = route('admin.staff-devices');
        $save  = route('admin.staff-devices.numbers');
        $this->get($page)->assertOk()->assertSee('Numbers Nobody Has')->assertSee('2 scan(s)');

        $this->submitForm($page, $save, ["numbers[{$admin->id}]" => '07'])->assertSessionHasErrorsIn('numbers', 'numbers');
        session()->forget(['errors', '_old_input']);
        $this->submitForm($page, $save, ["numbers[{$admin->id}]" => '7', "numbers[{$this->teacher->id}]" => '0055'])->assertSessionHasNoErrors();
        $this->assertSame(['7', '55'], [$admin->fresh()->device_number, $this->teacher->fresh()->device_number]);
        $this->assertSame(['status' => 'present', 'arrived_at' => '08:00', 'left_at' => '14:00'], $this->day());

        session()->forget('_old_input');
        $this->submitForm($page, $save, ["numbers[{$admin->id}]" => '55', "numbers[{$this->teacher->id}]" => ''])->assertSessionHasNoErrors();
        $this->assertSame('14:00', $this->day()['left_at']); // earlier scans stay with whoever made them
        $this->get($page)->assertDontSee('Numbers Nobody Has');
    }

    public function test_devices_belong_to_one_school_and_campus(): void
    {
        $other    = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $theirs   = $this->device('THEIRS', $other->id);
        $this->travelTo(Carbon::parse('2026-11-18 09:00'));
        $this->scan([['7', '08:00']], 'THEIRS')->assertOk();
        $this->assertNull($this->day());
        $this->assertNull(StaffScan::sole()->user_id);

        $this->signIn('admin');
        $page = route('admin.staff-devices');
        $this->submitForm($page, route('admin.staff-devices.store'), ['name' => 'Gate', 'serial' => 'THEIRS'])->assertSessionHasErrors('serial');
        session()->forget(['errors', '_old_input']);
        $this->submitForm($page, route('admin.staff-devices.store'), ['name' => 'Back gate', 'serial' => 'NEW9'])->assertSessionHasNoErrors();
        $this->get($page)->assertSee('Back gate')->assertDontSee('THEIRS')->assertDontSee('Numbers Nobody Has');
        $this->delete(route('admin.staff-devices.destroy', $theirs))->assertForbidden();

        $campus = Campus::create(['institution_id' => $this->teacher->institution_id, 'name' => 'Gulshan']);
        $role   = Role::where('institution_id', $campus->institution_id)->where('name', 'Principal')->sole();
        $this->actingAs(User::factory()->create(['institution_id' => $campus->institution_id, 'role_id' => $role->id, 'campus_id' => $campus->id]));
        $this->get($page)->assertOk()->assertDontSee('ABC123')->assertDontSee($this->teacher->name);
        $this->put(route('admin.staff-devices.numbers'), ['numbers' => [$this->teacher->id => '9']])->assertSessionHasNoErrors();
        $this->assertSame('7', $this->teacher->fresh()->device_number);
        $this->delete(route('admin.staff-devices.destroy', AttendanceDevice::where('serial', 'ABC123')->sole()))->assertForbidden();

        $this->signIn('admin');
        $this->delete(route('admin.staff-devices.destroy', AttendanceDevice::where('serial', 'ABC123')->sole()))->assertSessionHas('success');
    }
}
