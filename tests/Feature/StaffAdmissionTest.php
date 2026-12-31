<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Admission;
use App\Models\Campus;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\Student;
use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\SchoolTestCase;

/** Requests the office types in for a family that visits or phones. */
class StaffAdmissionTest extends SchoolTestCase
{
    private function enter(array $input = [])
    {
        return $this->submitForm('/admin/admissions/create', route('admin.admissions.store'), $input + [
            'full_name' => 'Walk In', 'grade_level_id' => GradeLevel::where('institution_id', auth()->user()->institution_id)->first()->id,
            'guardian_name' => 'Walk Father', 'guardian_phone' => '03111112222',
        ]);
    }

    private function acceptAndEnrol(Admission $admission)
    {
        $page = route('admin.admissions.show', $admission);
        $this->submitForm($page, route('admin.admissions.status', $admission), ['status' => 'accepted'])->assertSessionHasNoErrors();

        return $this->submitForm($page, route('admin.admissions.enroll', $admission));
    }

    public function test_a_request_without_any_email_goes_from_the_office_to_an_enrolled_student(): void
    {
        Notification::fake();
        $admin = $this->signIn('admin');
        // Another account without an email must not count as a clash.
        User::factory()->create(['institution_id' => $admin->institution_id, 'role_id' => $this->user('student')->role_id, 'email' => null]);
        $this->get('/admin/admissions')->assertSee(route('admin.admissions.create'));

        $this->enter()->assertSessionHasNoErrors();
        $admission = Admission::where('full_name', 'Walk In')->sole();
        $this->assertSame(['submitted', $admin->id, null], [$admission->status, $admission->entered_by, $admission->email]);
        $this->assertNotNull($admission->campus_id);
        $this->get('/admin/admissions')->assertSee('Walk In')->assertSee('03111112222');
        $this->get(route('admin.admissions.show', $admission))->assertSee("Entered by {$admin->name}");

        $this->acceptAndEnrol($admission)->assertSessionHas('success', fn ($text) => str_contains($text, 'No invitation'));
        $student = Student::whereHas('user', fn ($q) => $q->where('name', 'Walk In'))->sole();
        $this->assertSame('Walk Father', $student->guardians()->sole()->name);
        $this->assertSame('enrolled', $admission->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_emails_and_documents_are_kept_and_invitations_are_sent(): void
    {
        Notification::fake();
        Storage::fake('local');
        $this->signIn('admin');

        $this->enter(['email' => 'same@home.test', 'guardian_email' => 'same@home.test'])->assertSessionHasErrors('guardian_email');
        $this->enter(['documents[birth_certificate]' => UploadedFile::fake()->create('virus.exe', 5)])->assertSessionHasErrors('documents.birth_certificate');
        $this->assertSame(0, Admission::where('full_name', 'Walk In')->count());

        $this->enter(['email' => 'child@home.test', 'guardian_email' => 'father@home.test',
            'documents[birth_certificate]' => UploadedFile::fake()->create('birth.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
        $admission = Admission::where('full_name', 'Walk In')->sole();
        $this->get(route('admin.admissions.document', [$admission, $admission->documents()->sole()]))->assertDownload('birth.pdf');

        $this->acceptAndEnrol($admission)->assertSessionHas('success');
        Notification::assertSentTo(User::whereIn('email', ['child@home.test', 'father@home.test'])->get(), AccountInvitation::class);
    }

    public function test_staff_are_told_when_the_child_will_join_a_family_the_school_already_has(): void
    {
        $this->signIn('admin');
        $this->enter()->assertSessionHasNoErrors();
        $this->acceptAndEnrol(Admission::where('full_name', 'Walk In')->sole());

        $this->enter(['full_name' => 'Second Child', 'guardian_name' => 'Someone Else'])->assertSessionHasNoErrors();
        $second = Admission::where('full_name', 'Second Child')->sole();
        $page   = route('admin.admissions.show', $second);
        $this->get($page)->assertDontSee('already has a parent');
        $this->submitForm($page, route('admin.admissions.status', $second), ['status' => 'accepted']);
        $this->get($page)->assertSee('already has a parent')->assertSee('Walk Father');
    }

    public function test_requests_stay_inside_the_school_and_campus_of_the_staff_member(): void
    {
        $admin  = $this->user('admin');
        $school = $admin->institution_id;
        $main   = Campus::where('institution_id', $school)->sole();
        $second = Campus::create(['institution_id' => $school, 'name' => 'Gulshan']);
        $away   = Institution::create(['name' => 'Other School', 'code' => 'OTH']);
        $grade  = GradeLevel::create(['institution_id' => $away->id, 'name' => 'Away', 'order' => 1]);
        $valid  = ['full_name' => 'Walk In', 'grade_level_id' => GradeLevel::where('institution_id', $school)->first()->id,
            'academic_year_id' => AcademicYear::where('institution_id', $school)->first()->id, 'campus_id' => $second->id,
            'guardian_name' => 'F', 'guardian_phone' => '0311', 'guardian_relation' => 'father'];

        $this->actingAs($admin);
        $this->enter()->assertSessionHasErrors('campus_id');
        $this->post(route('admin.admissions.store'), ['grade_level_id' => $grade->id] + $valid)->assertSessionHasErrors('grade_level_id');

        $admin->update(['campus_id' => $second->id]);
        $this->actingAs($admin->fresh());
        $this->post(route('admin.admissions.store'), ['campus_id' => $main->id] + $valid)->assertSessionHasErrors('campus_id');
        $this->enter()->assertSessionHasNoErrors();
        $this->assertSame($second->id, Admission::where('full_name', 'Walk In')->sole()->campus_id);

        $this->signIn('teacher');
        $this->get('/admin/admissions/create')->assertForbidden();
        $this->post(route('admin.admissions.store'), $valid)->assertForbidden();
    }
}
