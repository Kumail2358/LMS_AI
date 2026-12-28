<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** Apart from the bank, so a question nobody has checked can never reach a quiz. The columns are those of "questions". */
    public function up(): void
    {
        Schema::create('question_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_level_id')->constrained()->cascadeOnDelete();
            $table->foreignId('syllabus_topic_id')->nullable()->constrained()->nullOnDelete();
            $table->string('difficulty', 10);
            $table->string('type', 10);
            $table->text('text');
            $table->json('options')->nullable();
            $table->json('answers');
            $table->text('explanation')->nullable();
            $table->decimal('marks', 5, 2)->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_drafts');
    }
};
