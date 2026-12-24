<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The class register. The older "attendance" table is per subject.
        Schema::create('daily_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_section_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('status', 10);
            $table->string('remarks')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'date']);
            $table->index(['class_section_id', 'date']);
        });

        $this->eachPrincipal(fn (array $permissions) => [...$permissions, 'attendance.manage']);
    }

    public function down(): void
    {
        $this->eachPrincipal(fn (array $permissions) => array_diff($permissions, ['attendance.manage']));
        Schema::dropIfExists('daily_attendance');
    }

    /** Principals run the school day, so existing ones get the new permission. */
    private function eachPrincipal(callable $change): void
    {
        foreach (DB::table('roles')->whereNotNull('institution_id')->where('name', 'Principal')->get(['id', 'permissions']) as $role) {
            $permissions = array_values(array_unique($change(json_decode($role->permissions ?? '[]', true))));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
