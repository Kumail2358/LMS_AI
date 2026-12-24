<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Institution;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\SchoolTestCase;

class CertificatesTest extends SchoolTestCase
{
    private function template(string $title = 'Character Certificate'): CertificateTemplate
    {
        return CertificateTemplate::where('institution_id', $this->user('admin')->institution_id)->where('title', $title)->sole();
    }

    private function issue(array $input = ['body' => "Ali has been good.\n\nSecond line."]): TestResponse
    {
        session()->forget('_old_input');
        $route = [Student::first(), $this->template()];

        return $this->submitForm(route('admin.certificates.create', $route), route('admin.certificates.store', $route), $input);
    }

    public function test_the_wording_is_filled_from_the_record_and_gaps_must_be_filled_by_hand(): void
    {
        $this->signIn('admin');
        $student = Student::first();
        $student->user->update(['name' => 'Bilal {class} Ahmed', 'gender' => 'male', 'date_of_birth' => null]);
        $student->update(['admission_date' => '2024-04-01']);

        $text = $this->template('School Leaving Certificate')->textFor($student->fresh());
        $this->assertStringContainsString("certify that Bilal {class} Ahmed, son of {$student->guardians->first()->name}, was", $text);
        $this->assertStringContainsString('Date of admission: 1 April 2024', $text);
        $this->assertStringContainsString('Date of birth: [Date of birth]', $text);

        $this->issue([])->assertSessionHasErrors('body');
        $this->issue(['body' => 'Done', 'issued_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('issued_on');
        $this->assertSame(0, Certificate::count());
    }

    public function test_issuing_numbers_and_the_public_check(): void
    {
        $this->signIn('admin');
        $this->issue()->assertSessionHas('success', 'Certificate C-00001 issued.');
        $this->issue()->assertSessionHas('success', 'Certificate C-00001 issued.'); // pressed twice
        $this->issue(['body' => 'Another one <b>bold</b>'])->assertSessionHas('success', 'Certificate C-00002 issued.');
        [$first, $second] = Certificate::orderBy('number')->get()->all();

        $this->get(route('admin.certificates.print', $first))->assertOk()->assertSee('C-00001')->assertSee('<svg', false);
        $this->get(route('admin.certificates', ['search' => 'c-00002']))->assertOk()->assertSee('C-00002')->assertDontSee('C-00001');

        // Later changes do not reach a printed certificate.
        Student::first()->user->update(['name' => 'Someone Else']);
        $this->template()->delete();

        auth()->logout();
        $this->get($first->checkUrl())->assertOk()->assertSee('This certificate is valid')->assertSee('Ali has been good.')->assertSee($first->student_name)->assertHeader('X-Robots-Tag', 'noindex');
        $this->get($second->checkUrl())->assertOk()->assertDontSee('<b>bold', false);
        $this->get(route('certificates.check', 'C-00001'))->assertNotFound()->assertSee('Certificate not found');

        $this->signIn('admin');
        $this->submitForm(route('admin.certificates.show', $first), route('admin.certificates.cancel', $first), ['cancel_reason' => 'Private reason'])->assertSessionHas('success');
        $this->post(route('admin.certificates.cancel', $first), ['cancel_reason' => 'Again'])->assertSessionHas('error');
        $this->get(route('admin.certificates.show', $first))->assertOk()->assertSee('Private reason');
        auth()->logout();
        $this->get($first->checkUrl())->assertOk()->assertSee('was cancelled')->assertDontSee('is valid')->assertDontSee('Ali has been good.')->assertDontSee('Private reason');
    }

    public function test_templates_can_be_changed_and_unknown_details_are_refused(): void
    {
        $this->signIn('admin');
        $page = route('admin.certificates.templates');
        $this->submitForm($page, route('admin.certificates.templates.store'), ['title' => 'Hope', 'body' => 'For {studnt_name}'])->assertSessionHasErrorsIn('newTemplate', 'body');
        $this->submitForm($page, route('admin.certificates.templates.store'), ['title' => 'Hope Certificate', 'body' => 'For {student_name}'])->assertSessionHasNoErrors();
        $hope = $this->template('Hope Certificate');
        $this->submitForm($page, route('admin.certificates.templates.update', $hope), ['title' => 'Character Certificate'])->assertSessionHasErrorsIn("template{$hope->id}", 'title');
        session()->forget(['errors', '_old_input']);
        $this->submitForm($page, route('admin.certificates.templates.update', $hope), ['body' => 'New'])->assertSessionHasNoErrors();
        $this->assertSame('New', $hope->fresh()->body);
        $this->delete(route('admin.certificates.templates.destroy', $hope))->assertSessionHas('success');
        $this->assertNull($hope->fresh());
    }

    public function test_schools_and_campuses_are_kept_apart(): void
    {
        $this->signIn('admin');
        $this->issue();
        $certificate = Certificate::sole();
        $student     = Student::first();

        $other = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $this->assertCount(count(CertificateTemplate::DEFAULTS), $other->certificateTemplates);
        $this->get(route('admin.certificates.create', [$student, $other->certificateTemplates->first()]))->assertForbidden();
        $this->delete(route('admin.certificates.templates.destroy', $other->certificateTemplates->first()))->assertForbidden();
        $this->assertTrue($other->roles()->where('name', 'Principal')->sole()->grants('certificates.manage'));

        $campus = Campus::create(['institution_id' => $student->institution_id, 'name' => 'Gulshan']);
        $role   = Role::create(['institution_id' => $student->institution_id, 'name' => 'Clerk', 'permissions' => ['certificates.manage']]);
        $this->actingAs(User::factory()->create(['institution_id' => $student->institution_id, 'role_id' => $role->id, 'campus_id' => $campus->id]));
        $this->get(route('admin.certificates', ['student' => $student->name]))->assertOk()->assertSee('No student found.')->assertDontSee('C-00001');
        foreach (['admin.certificates.show', 'admin.certificates.print'] as $name) {
            $this->get(route($name, $certificate))->assertForbidden();
        }
        $this->post(route('admin.certificates.cancel', $certificate), ['cancel_reason' => 'x'])->assertForbidden();
        $this->post(route('admin.certificates.store', [$student, $this->template()]), ['body' => 'x', 'issued_on' => today()->toDateString()])->assertForbidden();
        $this->get(route('admin.certificates.templates'))->assertForbidden();
        $this->put(route('admin.certificates.templates.update', $this->template()), ['title' => 'x', 'body' => 'x'])->assertForbidden();
    }
}
