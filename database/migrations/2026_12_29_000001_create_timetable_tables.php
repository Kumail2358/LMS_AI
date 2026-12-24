<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The bell times of a campus.
        Schema::create('periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->cascadeOnDelete();
            $table->string('name', 30);
            $table->string('starts_at', 5); // 08:00
            $table->string('ends_at', 5);
            $table->boolean('is_break')->default(false);
            $table->timestamps();
        });

        // One lesson each week. The class, teacher and semester come from the course.
        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('period_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day'); // 1 is Monday, 7 is Sunday
            $table->string('room', 50)->nullable();
            $table->timestamps();
            $table->unique(['course_id', 'period_id', 'day']);
        });

        Schema::table('institutions', fn (Blueprint $table) => $table->json('school_days')->nullable());
    }

    public function down(): void
    {
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn('school_days'));
        Schema::dropIfExists('lessons');
        Schema::dropIfExists('periods');
    }
};
