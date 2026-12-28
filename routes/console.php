<?php

use App\Messaging\WhatsAppChannel;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Role;
use App\Services\HomeworkReminders;
use App\Services\Messenger;
use App\Services\MonthlyChallans;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('fees:late-fines', function () {
    $this->info(Invoice::applyLateFines() . ' invoice(s) changed.');
})->purpose('Bring late fines up to date in every school')->dailyAt('00:30');

Artisan::command('fees:monthly-challans', function (MonthlyChallans $challans) {
    $this->info($challans->createDue() . ' challan(s) created.');
})->purpose('Create this month\'s challans in schools that have them made automatically')->dailyAt('00:45');

// After school, so families hear about it with the evening still ahead.
Artisan::command('homework:remind', function (HomeworkReminders $reminders) {
    $this->info($reminders->send() . ' student(s) reminded.');
})->purpose('Remind families of homework due by the end of tomorrow')->dailyAt('16:00')->withoutOverlapping(10);

Artisan::command('messages:send', function (Messenger $messenger) {
    $this->info($messenger->deliver() . ' message(s) sent.');
})->purpose('Send the emails and other messages that are waiting')->everyMinute()->withoutOverlapping(10);

Artisan::command('whatsapp:templates', function (WhatsAppChannel $whatsApp) {
    if (!$whatsApp->isConnected() || !config('messaging.whatsapp.account_id')) {
        $this->error('Set WHATSAPP_TOKEN, WHATSAPP_PHONE_ID and WHATSAPP_ACCOUNT_ID in .env first.');

        return 1;
    }

    $failed = false;
    foreach (config('messaging.whatsapp.templates') as $template) {
        try {
            $this->info("{$template['name']}: {$whatsApp->submitTemplate($template)}");
        } catch (Throwable $problem) {
            $failed = true;
            $this->error("{$template['name']}: {$problem->getMessage()}");
        }
    }

    return $failed ? 1 : 0;
})->purpose('Send the WhatsApp message texts to Meta for approval');

// The first person of a school has nobody to invite them, so the school starts here.
Artisan::command('school:create', function () {
    $adminRole = Role::where('slug', 'admin')->first();

    if (!$adminRole) {
        $this->error('Run "php artisan db:seed --force" first. It creates the basic roles.');

        return 1;
    }

    $details = [
        'school' => $this->ask('Name of the school'),
        'code'   => $this->ask('Short code for the school, such as CGS'),
        'plan'   => $this->choice('Plan', array_keys(Institution::PLANS), 'basic'),
        'admin'  => $this->ask('Name of the first admin'),
        'email'  => $this->ask('Email of the first admin'),
    ];
    $validator = Validator::make($details, [
        'school' => 'required|string|max:255',
        'code'   => 'required|string|max:50|unique:institutions,code',
        'admin'  => 'required|string|max:255',
        'email'  => 'required|email|max:255|unique:users,email',
    ]);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $problem) {
            $this->error($problem);
        }

        return 1;
    }

    $admin = DB::transaction(function () use ($details, $adminRole) {
        $school = Institution::create(['name' => $details['school'], 'code' => $details['code']]);
        $school->forceFill(['plan' => $details['plan']])->save();

        // Nobody knows this password: the admin chooses their own through the link.
        return $school->users()->create([
            'role_id' => $adminRole->id, 'name' => $details['admin'], 'email' => $details['email'],
            'password' => Hash::make(Str::random(40)), 'is_active' => true,
        ]);
    });

    $this->info("{$details['school']} is ready.");

    if ($admin->sendInvitation()) {
        $this->info("An email to {$admin->email} has a link to choose a password.");
    } else {
        $this->warn('The email could not be sent. Give the admin this link to choose a password. It works for 7 days:');
        $this->line(route('invitation.accept', ['token' => Password::broker('invitations')->createToken($admin), 'email' => $admin->email]));
    }
})->purpose('Create a school and its first admin');

// Plans are set by whoever runs the platform, never by a school.
Artisan::command('school:list', function () {
    $this->table(['Code', 'School', 'Plan', 'Billable students', 'AI this month'], Institution::orderBy('name')->get()->map(fn (Institution $school) => [
        $school->code, $school->name, Institution::PLANS[$school->plan], $school->billableStudentCount(),
        sprintf('$%.2f of $%.2f', $school->aiUsed(), $school->aiLimit()),
    ]));
})->purpose('List schools with their plan, the number of students to bill for and what their AI cost');

Artisan::command('school:plan {code : The school code} {plan : basic, standard or premium}', function (string $code, string $plan) {
    $school = Institution::where('code', $code)->first();

    if (!$school || !isset(Institution::PLANS[$plan])) {
        $this->error($school ? 'The plan must be one of: ' . implode(', ', array_keys(Institution::PLANS)) . '.' : "No school has the code {$code}.");

        return 1;
    }

    $school->forceFill(['plan' => $plan])->save();
    $this->info("{$school->name} is now on " . Institution::PLANS[$plan] . '.');
})->purpose('Change the plan of a school');

// The platform pays for the AI, so a school chooses its own limit only up to this.
Artisan::command('school:ai-max {code : The school code} {rupees : Rupees a month for each student, 0 to stop AI, or "usual"}', function (string $code, string $rupees) {
    $school = Institution::where('code', $code)->first();

    if (!$school || ($rupees !== 'usual' && (!is_numeric($rupees) || $rupees < 0 || $rupees > 100000))) {
        $this->error($school ? 'The maximum must be a number from 0 to 100000, or "usual".' : "No school has the code {$code}.");

        return 1;
    }

    $school->forceFill(['ai_max_rupees_per_student' => $rupees === 'usual' ? null : $rupees])->save();
    $this->info(sprintf('%s can choose up to Rs. %s for each student. Its limit is now Rs. %s.', $school->name, $school->aiMaxRupeesPerStudent(), $school->aiRupeesPerStudent()));
})->purpose('Change the highest AI limit a school can choose');
