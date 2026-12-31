<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Empty for a student who was placed in a section before it had courses. Adding a course enrols them in it.
        Schema::table('enrollments', fn (Blueprint $table) => $table->foreignId('course_id')->nullable()->change());

        Schema::table('parents_guardians', fn (Blueprint $table) => $table->string('cnic', 30)->nullable()->after('relation'));
    }

    public function down(): void
    {
        DB::table('enrollments')->whereNull('course_id')->delete();
        Schema::table('enrollments', fn (Blueprint $table) => $table->foreignId('course_id')->nullable(false)->change());
        Schema::table('parents_guardians', fn (Blueprint $table) => $table->dropColumn('cnic'));
    }
};
