<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('message_deliveries', function (Blueprint $table) {
            $table->string('type', 20)->default('message')->after('channel');
            // The provider's own id for the message. Its delivery reports name it.
            $table->string('provider_id')->nullable()->index()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('message_deliveries', function (Blueprint $table) {
            $table->dropIndex(['provider_id']);
            $table->dropColumn(['type', 'provider_id']);
        });
    }
};
