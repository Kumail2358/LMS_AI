<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
        });

        // Vouchers are never changed or deleted. A wrong one is cancelled and keeps its number.
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->date('spent_on');
            $table->string('payee', 100);
            $table->string('description', 500)->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);
            $table->string('reference', 100)->nullable();
            $table->string('bill_path')->nullable();
            $table->string('bill_name')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'number']);
            $table->index(['institution_id', 'spent_on']);
        });

        // The same starting points a new school gets.
        $now = ['created_at' => now(), 'updated_at' => now()];
        foreach (DB::table('institutions')->pluck('id') as $id) {
            DB::table('expense_categories')->insert(array_map(fn (string $name) => ['institution_id' => $id, 'name' => $name] + $now,
                ['Rent', 'Electricity, gas and water', 'Stationery and printing', 'Repairs', 'Transport', 'Other']));
        }

        $this->eachAccountant(fn (array $permissions) => [...$permissions, 'expenses.manage']);
    }

    public function down(): void
    {
        $this->eachAccountant(fn (array $permissions) => array_diff($permissions, ['expenses.manage']));
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }

    private function eachAccountant(callable $change): void
    {
        foreach (DB::table('roles')->whereNotNull('institution_id')->where('name', 'Accountant')->get(['id', 'permissions']) as $role) {
            $permissions = array_values(array_unique($change(json_decode($role->permissions ?? '[]', true))));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
