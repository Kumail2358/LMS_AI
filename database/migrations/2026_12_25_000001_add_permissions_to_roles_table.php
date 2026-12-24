<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            // Empty for the four built-in roles, which every school shares.
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->json('permissions')->nullable();
        });

        // Schools created later get these from Institution::booted().
        $roles = [
            'Principal'  => ['admissions.manage', 'academics.manage', 'students.view', 'students.manage', 'records.manage', 'fees.view', 'announcements.manage'],
            'Accountant' => ['fees.view', 'fees.manage'],
        ];
        foreach (DB::table('institutions')->pluck('id') as $institutionId) {
            foreach ($roles as $name => $permissions) {
                DB::table('roles')->insert([
                    'institution_id' => $institutionId,
                    'name'           => $name,
                    'slug'           => 'staff-' . strtolower(Str::ulid()),
                    'permissions'    => json_encode($permissions),
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('roles')->whereNotNull('institution_id')->delete();

        Schema::table('roles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('institution_id');
            $table->dropColumn('permissions');
        });
    }
};
