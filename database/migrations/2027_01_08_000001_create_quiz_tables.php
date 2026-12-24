<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_level_id')->constrained()->cascadeOnDelete();
            $table->foreignId('syllabus_topic_id')->nullable()->constrained()->nullOnDelete();
            $table->string('difficulty', 10);
            $this->questionColumns($table);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('instructions')->nullable();
            $table->dateTime('opens_at');
            $table->dateTime('closes_at');
            $table->unsignedSmallInteger('minutes')->nullable(); // empty means until it closes
            $table->boolean('shuffle')->default(true);
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
        });

        // A copy of the bank's question, so changing the bank never changes a quiz that was set or taken.
        Schema::create('quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('position');
            $this->questionColumns($table);
            $table->timestamps();
            $table->unique(['quiz_id', 'question_id']);
        });

        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ends_at');
            $table->dateTime('submitted_at')->nullable();
            $table->json('answers')->nullable(); // by quiz question id
            $table->json('marks')->nullable();   // by quiz question id, once submitted
            $table->decimal('score', 7, 2)->nullable();
            $table->timestamps();
            $table->unique(['quiz_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('quiz_questions');
        Schema::dropIfExists('quizzes');
        Schema::dropIfExists('questions');
    }

    private function questionColumns(Blueprint $table): void
    {
        $table->string('type', 10);
        $table->text('text');
        $table->json('options')->nullable();
        $table->json('answers'); // numbers of the right options, or the accepted typed answers
        $table->text('explanation')->nullable();
        $table->decimal('marks', 5, 2)->default(1);
    }
};
