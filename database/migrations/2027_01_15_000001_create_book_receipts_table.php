<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The numbers of the office's paper receipt book. Each campus has a book of its own.
        Schema::create('book_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->timestamps();
            $table->unique(['campus_id', 'number']);
        });

        Schema::table('payments', function (Blueprint $table) {
            // Shared by the payments that are on one paper receipt.
            $table->foreignId('book_receipt_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('book_receipt_id'));
        Schema::dropIfExists('book_receipts');
    }
};
