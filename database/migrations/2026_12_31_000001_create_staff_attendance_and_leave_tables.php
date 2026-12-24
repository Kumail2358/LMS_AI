<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('staff_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('status', 10);
            $table->string('arrived_at', 5)->nullable(); // 08:00
            $table->string('left_at', 5)->nullable();
            $table->string('remarks')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'date']);
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->unsignedSmallInteger('days_per_year')->nullable(); // empty means no limit
            $table->boolean('is_paid')->default(true);
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->boolean('is_half_day')->default(false);
            $table->decimal('days', 5, 1); // school days only
            $table->string('reason', 500)->nullable();
            $table->string('status', 10)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'from_date']);
            $table->index('status');
        });

        Schema::table('institutions', function (Blueprint $table) {
            $table->string('staff_starts_at', 5)->nullable();
            $table->unsignedSmallInteger('staff_grace_minutes')->default(0);
        });

        // The same starting points a new school gets.
        $now = ['created_at' => now(), 'updated_at' => now()];
        foreach (DB::table('institutions')->pluck('id') as $id) {
            DB::table('leave_types')->insert([
                ['institution_id' => $id, 'name' => 'Casual leave', 'days_per_year' => 10, 'is_paid' => true] + $now,
                ['institution_id' => $id, 'name' => 'Sick leave', 'days_per_year' => 8, 'is_paid' => true] + $now,
                ['institution_id' => $id, 'name' => 'Unpaid leave', 'days_per_year' => null, 'is_paid' => false] + $now,
            ]);
        }

        $this->eachPrincipal(fn (array $permissions) => [...$permissions, 'staff.manage']);
    }

    public function down(): void
    {
        $this->eachPrincipal(fn (array $permissions) => array_diff($permissions, ['staff.manage']));
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn(['staff_starts_at', 'staff_grace_minutes']));
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_types');
        Schema::dropIfExists('staff_attendance');
    }

    private function eachPrincipal(callable $change): void
    {
        foreach (DB::table('roles')->whereNotNull('institution_id')->where('name', 'Principal')->get(['id', 'permissions']) as $role) {
            $permissions = array_values(array_unique($change(json_decode($role->permissions ?? '[]', true))));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
