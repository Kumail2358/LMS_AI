<?php

use App\Models\Institution;
use App\Models\Invoice;
use App\Services\Messenger;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('fees:late-fines', function () {
    $this->info(Invoice::applyLateFines() . ' invoice(s) changed.');
})->purpose('Bring late fines up to date in every school')->dailyAt('00:30');

Artisan::command('messages:send', function (Messenger $messenger) {
    $this->info($messenger->deliver() . ' message(s) sent.');
})->purpose('Send the emails and other messages that are waiting')->everyMinute()->withoutOverlapping(10);

// Plans are set by whoever runs the platform, never by a school.
Artisan::command('school:list', function () {
    $this->table(['Code', 'School', 'Plan', 'Billable students'], Institution::orderBy('name')->get()->map(fn (Institution $school) => [
        $school->code, $school->name, Institution::PLANS[$school->plan], $school->billableStudentCount(),
    ]));
})->purpose('List schools with their plan and the number of students to bill for');

Artisan::command('school:plan {code : The school code} {plan : basic, standard or premium}', function (string $code, string $plan) {
    $school = Institution::where('code', $code)->first();

    if (!$school || !isset(Institution::PLANS[$plan])) {
        $this->error($school ? 'The plan must be one of: ' . implode(', ', array_keys(Institution::PLANS)) . '.' : "No school has the code {$code}.");

        return 1;
    }

    $school->forceFill(['plan' => $plan])->save();
    $this->info("{$school->name} is now on " . Institution::PLANS[$plan] . '.');
})->purpose('Change the plan of a school');
