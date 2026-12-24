<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('diary_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->text('classwork')->nullable();
            $table->text('homework')->nullable();
            $table->foreignId('written_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['course_id', 'date']);
        });

        Schema::table('assignments', function (Blueprint $table) {
            $table->boolean('online_submission')->default(true); // false for work done in a notebook
            $table->dateTime('reminded_at')->nullable();
            $table->index('due_date');
        });
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->dropIndex(['due_date']);
            $table->dropColumn(['online_submission', 'reminded_at']);
        });
        Schema::dropIfExists('diary_entries');
    }
};
