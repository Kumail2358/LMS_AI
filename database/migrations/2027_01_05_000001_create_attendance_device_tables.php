<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('attendance_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->string('name', 50);
            $table->string('serial', 50)->unique();
            $table->string('stamp', 30)->default('0'); // how far the device got, in its own counting
            $table->dateTime('last_seen_at')->nullable();
            $table->string('problem')->nullable();
            $table->timestamps();
        });

        Schema::create('staff_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_device_id')->constrained()->cascadeOnDelete();
            $table->string('number', 24);
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // empty until the number is given to someone
            $table->dateTime('scanned_at');
            $table->unique(['attendance_device_id', 'number', 'scanned_at']);
            $table->index(['user_id', 'scanned_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('device_number', 24)->nullable();
            $table->unique(['device_number', 'institution_id']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['device_number', 'institution_id']);
            $table->dropColumn('device_number');
        });
        Schema::dropIfExists('staff_scans');
        Schema::dropIfExists('attendance_devices');
    }
};
