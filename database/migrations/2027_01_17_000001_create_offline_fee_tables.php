<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The computers that may take fees without internet. A campus has one at a time, and old ones stay for their receipts.
        Schema::create('offline_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->uuid('device');
            $table->string('name', 60);
            $table->foreignId('chosen_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();
            $table->unique(['campus_id', 'device']);
        });

        // Every payment such a computer took, also the ones that no longer fit the vouchers, because the money has been taken.
        Schema::create('offline_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offline_counter_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('taken_on');
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);
            $table->json('details');
            $table->string('status', 20);
            $table->string('problem')->nullable();
            // The payments it became.
            $table->string('group_id', 26)->nullable()->index();
            $table->string('note')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->unique(['offline_counter_id', 'number']);
            $table->index(['institution_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_payments');
        Schema::dropIfExists('offline_counters');
    }
};
