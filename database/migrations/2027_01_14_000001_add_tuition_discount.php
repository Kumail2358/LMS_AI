<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('fee_types', function (Blueprint $table) {
            // The part of the monthly fee that a half fee student pays half of.
            $table->boolean('is_tuition')->default(false);
        });
        // A best guess from the name. The office can change it on the Fee Types page.
        DB::table('fee_types')->whereRaw("lower(name) like '%tuition%' or lower(name) in ('monthly fee', 'monthly fees', 'school fee')")->update(['is_tuition' => true]);

        Schema::table('students', function (Blueprint $table) {
            $table->decimal('tuition_discount_percent', 5, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn('tuition_discount_percent'));
        Schema::table('fee_types', fn (Blueprint $table) => $table->dropColumn('is_tuition'));
    }
};
