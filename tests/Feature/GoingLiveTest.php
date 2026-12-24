<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AccountInvitation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Tests\SchoolTestCase;

/** Starts from an empty database, as a new live site does. */
class GoingLiveTest extends SchoolTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Take away the demo school that the other tests use.
        Schema::withoutForeignKeyConstraints(fn () => collect([Institution::class, User::class, Role::class])
            ->each(fn (string $model) => $model::query()->delete()));
    }

    private function createSchool(string $email = 'head@school.test'): PendingCommand
    {
        return $this->artisan('school:create')
            ->expectsQuestion('Name of the school', 'City Grammar')
            ->expectsQuestion('Short code for the school, such as CGS', 'CGS')
            ->expectsQuestion('Plan', 'standard')
            ->expectsQuestion('Name of the first admin', 'Sana Malik')
            ->expectsQuestion('Email of the first admin', $email);
    }

    public function test_an_empty_live_site_gets_its_first_school_and_admin(): void
    {
        Notification::fake();
        $this->artisan('school:create')->expectsOutputToContain('db:seed')->assertFailed();

        $this->app['env'] = 'production';
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();
        $this->assertSame([4, 0, 0], [Role::count(), Institution::count(), User::count()]);

        $this->createSchool()->assertSuccessful()->execute();

        $admin = User::sole();
        $this->assertSame(['City Grammar', 'standard', 'admin'], [$admin->institution->name, $admin->institution->plan, $admin->role->slug]);
        Notification::assertSentTo($admin, AccountInvitation::class);

        // The same school or person cannot be added twice.
        $this->createSchool()->assertFailed()->execute();
        $this->assertSame([1, 1], [Institution::count(), User::count()]);
    }

    public function test_without_email_the_command_shows_a_link_that_works(): void
    {
        Role::create(['slug' => 'admin', 'name' => 'Admin']);
        config(['mail.default' => 'log']);

        $this->createSchool()->expectsOutputToContain('/invitation/')->assertSuccessful()->execute();
        $admin = User::sole();

        $token = Password::broker('invitations')->createToken($admin);
        $this->post('/invitation', ['token' => $token, 'email' => $admin->email, 'password' => 'a-Good-pass-1', 'password_confirmation' => 'a-Good-pass-1'])
            ->assertRedirect('/login')->assertSessionHasNoErrors();
        $this->post('/login', ['institution_id' => $admin->institution_id, 'email' => $admin->email, 'password' => 'a-Good-pass-1'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
    }

    public function test_a_trusted_proxy_can_say_that_the_visitor_used_https(): void
    {
        Route::get('/address', fn () => asset('sw.js'));
        $visit = fn () => $this->get('/address', ['X-Forwarded-Proto' => 'https'])->getContent();

        $this->assertStringStartsWith('http://', $visit());
        config(['trustedproxy.proxies' => '127.0.0.1']);
        $this->assertStringStartsWith('https://', $visit());
    }

    public function test_a_class_can_sign_in_together_but_guessing_one_password_is_stopped(): void
    {
        foreach (range(1, 40) as $pupil) {
            $this->post('/login', ['email' => "pupil{$pupil}@school.test"])->assertRedirect();
        }

        foreach (range(1, 10) as $guess) {
            $this->post('/login', ['email' => 'head@school.test'])->assertRedirect();
        }
        $this->post('/login', ['email' => 'HEAD@school.test'])->assertTooManyRequests();
    }

    public function test_the_public_application_form_cannot_be_flooded(): void
    {
        foreach (range(1, 30) as $try) {
            $this->post('/apply/step1')->assertRedirect();
        }
        $this->post('/apply/step1')->assertTooManyRequests();
        $this->post('/forgot-password')->assertRedirect();
    }
}
