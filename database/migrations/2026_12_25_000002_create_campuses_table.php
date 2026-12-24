<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** Tables whose rows always belong to one campus. */
    private const TABLES = ['students', 'class_sections', 'invoices', 'admissions'];

    public function up(): void
    {
        Schema::create('campuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'name']);
        });

        foreach ([...self::TABLES, 'users'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('campus_id')->nullable()->constrained('campuses')->restrictOnDelete();
            });
        }

        // Existing records move to a main campus. Existing users stay without one, which means all campuses.
        foreach (DB::table('institutions')->pluck('id') as $institutionId) {
            $campusId = DB::table('campuses')->insertGetId([
                'institution_id' => $institutionId, 'name' => 'Main Campus', 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (self::TABLES as $name) {
                DB::table($name)->where('institution_id', $institutionId)->update(['campus_id' => $campusId]);
            }
        }
    }

    public function down(): void
    {
        foreach ([...self::TABLES, 'users'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('campus_id'));
        }
        Schema::dropIfExists('campuses');
    }
};
