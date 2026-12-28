<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            // The day the next month's challans are made. Empty when the school makes them by hand.
            $table->date('next_challans_on')->nullable();
            $table->unsignedTinyInteger('challan_due_days')->default(10);
        });

        Schema::table('payments', function (Blueprint $table) {
            // Shared by the payments of several bills that were paid together, which have one receipt.
            $table->ulid('group_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['group_id']);
            $table->dropColumn('group_id');
        });
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn(['next_challans_on', 'challan_due_days']));
    }
};
