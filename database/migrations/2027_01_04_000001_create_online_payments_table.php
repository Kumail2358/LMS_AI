<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->string('onebill_prefix', 10)->nullable();
            $table->text('onebill_secret')->nullable();
        });

        // Every payment 1BILL reports, also the ones that match no unpaid challan, because the money has been taken.
        Schema::create('online_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 20);
            $table->string('bank_reference', 50);
            $table->dateTime('paid_at');
            $table->decimal('amount', 12, 2);
            $table->string('bank', 20)->nullable();
            $table->string('status', 20);
            $table->string('problem')->nullable();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'reference', 'bank_reference', 'paid_at'], 'online_payments_once');
            $table->index(['institution_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn(['onebill_prefix', 'onebill_secret']));
    }
};
