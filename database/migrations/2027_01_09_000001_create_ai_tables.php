<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->decimal('ai_rupees_per_student', 8, 2)->nullable();     // chosen by the school, empty means the usual limit
            $table->decimal('ai_max_rupees_per_student', 8, 2)->nullable(); // set by the platform, empty means the usual maximum
        });

        Schema::create('ai_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('feature', 30);
            $table->string('model', 60);
            $table->string('status', 20);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost', 12, 6); // US dollars
            $table->timestamps();
            $table->index(['institution_id', 'created_at']);
        });

        Schema::create('ai_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->cascadeOnDelete(); // empty means the whole school
            $table->date('month');
            $table->boolean('with_money');
            $table->json('figures');
            $table->json('content');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_reports');
        Schema::dropIfExists('ai_requests');
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn(['ai_rupees_per_student', 'ai_max_rupees_per_student']));
    }
};
