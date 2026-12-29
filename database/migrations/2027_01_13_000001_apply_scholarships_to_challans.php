<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('student_scholarships', function (Blueprint $table) {
            // A student holds a scholarship once, for one stretch of months.
            $table->unique(['student_id', 'scholarship_id']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            // What "discount" is made of: [{name, amount}]. Copied, so later changes leave old challans alone.
            $table->json('discount_lines')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('discount_lines'));

        Schema::table('student_scholarships', function (Blueprint $table) {
            // MySQL uses the unique index for the student foreign key, so give it another first.
            $table->index('student_id');
            $table->dropUnique(['student_id', 'scholarship_id']);
        });
    }
};
