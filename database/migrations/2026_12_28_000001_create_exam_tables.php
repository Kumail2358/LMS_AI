<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->string('name'); // First Term, Mid Year, Final
            $table->timestamp('date_sheet_published_at')->nullable();
            $table->timestamp('results_published_at')->nullable();
            $table->timestamps();
            $table->unique(['academic_year_id', 'name']);
        });

        Schema::create('exam_papers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_level_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->decimal('total_marks', 6, 2);
            $table->decimal('pass_marks', 6, 2);
            $table->date('date')->nullable();
            $table->string('starts_at', 5)->nullable(); // 09:00
            $table->string('ends_at', 5)->nullable();
            $table->string('room', 50)->nullable();
            $table->timestamps();
            $table->unique(['exam_id', 'grade_level_id', 'subject_id']);
        });

        Schema::create('exam_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_paper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->decimal('marks', 6, 2)->nullable(); // empty when absent
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['exam_paper_id', 'student_id']);
        });

        Schema::table('institutions', fn (Blueprint $table) => $table->json('grading_scale')->nullable());

        $this->eachPrincipal(fn (array $permissions) => [...$permissions, 'exams.manage']);
    }

    public function down(): void
    {
        $this->eachPrincipal(fn (array $permissions) => array_diff($permissions, ['exams.manage']));
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn('grading_scale'));
        Schema::dropIfExists('exam_marks');
        Schema::dropIfExists('exam_papers');
        Schema::dropIfExists('exams');
    }

    private function eachPrincipal(callable $change): void
    {
        foreach (DB::table('roles')->whereNotNull('institution_id')->where('name', 'Principal')->get(['id', 'permissions']) as $role) {
            $permissions = array_values(array_unique($change(json_decode($role->permissions ?? '[]', true))));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
