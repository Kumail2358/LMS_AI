<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // What a person earns each month now. Past months are kept on the payslips.
        Schema::create('salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('basic', 12, 2);
            $table->json('items')->nullable(); // [{name, kind: allowance|deduction, amount}]
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('account')->nullable();
            $table->timestamps();
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            // Money records stay, so an account with payslips cannot be deleted.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('month');
            $table->json('lines');       // worked out from the salary and attendance: [{label, amount}]
            $table->json('adjustments'); // added by hand for this month
            $table->json('days');
            $table->decimal('earnings', 12, 2);
            $table->decimal('deductions', 12, 2);
            $table->decimal('net', 12, 2);
            $table->string('account')->nullable();
            $table->string('status', 10)->default('draft');
            $table->date('paid_on')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'month']);
            $table->index(['institution_id', 'month']);
        });

        Schema::table('institutions', function (Blueprint $table) {
            $table->unsignedTinyInteger('payroll_days')->default(30);
            $table->unsignedTinyInteger('payroll_lates_per_day')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn(['payroll_days', 'payroll_lates_per_day']));
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('salaries');
    }
};
