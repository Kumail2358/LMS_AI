<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The fees a scholarship takes from. One with none here takes from the whole bill, as they all did before.
        Schema::create('fee_type_scholarship', function (Blueprint $table) {
            $table->foreignId('scholarship_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_type_id')->constrained()->cascadeOnDelete();
            $table->primary(['scholarship_id', 'fee_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_type_scholarship');
    }
};
