<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // What each class pays, per campus.
        Schema::create('class_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->cascadeOnDelete();
            $table->foreignId('grade_level_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_type_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->timestamps();
            $table->unique(['campus_id', 'grade_level_id', 'fee_type_id']);
        });

        // Optional fees a student has signed up for, such as transport.
        Schema::create('fee_type_student', function (Blueprint $table) {
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_type_id')->constrained()->cascadeOnDelete();
            $table->primary(['student_id', 'fee_type_id']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->decimal('fee_discount_percent', 5, 2)->default(0);
        });

        Schema::table('invoices', function (Blueprint $table) {
            // Empty for a monthly challan, whose fees are in invoice_items.
            $table->foreignId('fee_type_id')->nullable()->change();
            $table->date('billing_month')->nullable();
            $table->decimal('late_fine', 10, 2)->default(0);
            $table->boolean('late_fine_waived')->default(false);
            // Running a month twice can never bill a student twice.
            $table->unique(['student_id', 'billing_month']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->decimal('amount', 10, 2);
        });

        Schema::table('institutions', function (Blueprint $table) {
            $table->string('late_fine_type', 10)->default('none');
            $table->decimal('late_fine_amount', 10, 2)->default(0);
            $table->decimal('late_fine_max', 10, 2)->nullable();
            $table->unsignedSmallInteger('late_fine_grace_days')->default(0);
            $table->date('late_fine_from')->nullable();
            $table->text('challan_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn([
            'late_fine_type', 'late_fine_amount', 'late_fine_max', 'late_fine_grace_days', 'late_fine_from', 'challan_note',
        ]));
        Schema::dropIfExists('invoice_items');

        // Monthly challans cannot exist without a fee type, which the old table requires.
        DB::table('invoices')->whereNull('fee_type_id')->delete();
        Schema::table('invoices', function (Blueprint $table) {
            // MySQL uses the unique index for the student foreign key, so give it another first.
            $table->index('student_id');
            $table->dropUnique(['student_id', 'billing_month']);
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['billing_month', 'late_fine', 'late_fine_waived']);
            $table->foreignId('fee_type_id')->nullable(false)->change();
        });

        Schema::table('students', fn (Blueprint $table) => $table->dropColumn('fee_discount_percent'));
        Schema::dropIfExists('fee_type_student');
        Schema::dropIfExists('class_fees');
    }
};
