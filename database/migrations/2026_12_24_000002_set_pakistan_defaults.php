<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Changes the defaults for new records only. Existing schools keep their settings. */
    public function up(): void
    {
        $this->setDefaults('Asia/Karachi', 'PKR');
    }

    public function down(): void
    {
        $this->setDefaults('UTC', 'USD');
    }

    private function setDefaults(string $timezone, string $currency): void
    {
        Schema::table('institutions', function (Blueprint $table) use ($timezone, $currency) {
            $table->string('timezone')->default($timezone)->change();
            $table->string('currency', 10)->default($currency)->change();
        });

        Schema::table('payments', function (Blueprint $table) use ($currency) {
            $table->string('currency', 10)->default($currency)->change();
        });
    }
};
