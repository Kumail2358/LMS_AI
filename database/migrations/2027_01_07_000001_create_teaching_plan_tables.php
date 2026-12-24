<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // One syllabus for each subject in each class, used by every section and kept from year to year.
        Schema::create('syllabus_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_level_id')->constrained()->cascadeOnDelete();
            $table->string('chapter', 100)->nullable();
            $table->string('title');
            $table->unsignedSmallInteger('position');
            $table->timestamps();
        });

        Schema::create('weekly_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->date('week'); // its Monday
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['course_id', 'week']);
        });

        Schema::create('syllabus_topic_weekly_plan', function (Blueprint $table) {
            $table->foreignId('weekly_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('syllabus_topic_id')->constrained()->cascadeOnDelete();
            $table->primary(['weekly_plan_id', 'syllabus_topic_id'], 'plan_topic_primary');
        });

        // Kept by section, so a topic stays covered when the next term's course starts.
        Schema::create('covered_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('syllabus_topic_id')->constrained()->cascadeOnDelete();
            $table->date('covered_on');
            $table->timestamps();
            $table->unique(['class_section_id', 'syllabus_topic_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('covered_topics');
        Schema::dropIfExists('syllabus_topic_weekly_plan');
        Schema::dropIfExists('weekly_plans');
        Schema::dropIfExists('syllabus_topics');
    }
};
