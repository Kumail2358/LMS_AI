<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            // Most children whose family walks in or phones have no email of their own.
            $table->string('email')->nullable()->change();
            // Empty when the family applied by themselves on the website.
            $table->foreignId('entered_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('admissions')->whereNull('email')->update(['email' => '']);

        Schema::table('admissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('entered_by');
            $table->string('email')->nullable(false)->change();
        });
    }
};
