<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Student master record - a compiled/auditable view of student's entire history
        Schema::create('student_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->decimal('gpa', 4, 2)->nullable();
            $table->decimal('cumulative_gpa', 4, 2)->nullable();
            $table->integer('attendance_percentage')->nullable();
            $table->integer('total_credits')->default(0);
            $table->integer('earned_credits')->default(0);
            $table->decimal('total_fees', 10, 2)->default(0);
            $table->decimal('paid_fees', 10, 2)->default(0);
            $table->string('class_rank')->nullable();
            $table->text('conduct_remarks')->nullable();
            $table->json('awards')->nullable(); // merit, attendance, sports
            $table->timestamps();
            $table->unique(['student_id','academic_year_id']);
        });

        Schema::create('disciplinary_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reported_by')->constrained('users')->cascadeOnDelete();
            $table->string('type'); // warning, suspension, detention, commendation
            $table->text('description');
            $table->date('incident_date');
            $table->text('action_taken')->nullable();
            $table->boolean('is_visible_to_parent')->default(true);
            $table->timestamps();
        });

        Schema::create('extracurricular_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('activity_name');
            $table->string('category'); // sport, club, arts, community_service
            $table->string('role')->nullable(); // captain, member, leader
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('achievement')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extracurricular_activities');
        Schema::dropIfExists('disciplinary_records');
        Schema::dropIfExists('student_records');
    }
};
