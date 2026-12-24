<?php

use App\Models\CertificateTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('certificate_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            $table->text('body');
            $table->timestamps();
            $table->unique(['institution_id', 'title']);
        });

        // The wording is copied in, so later changes to a template or a student leave it as it was printed.
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained('campuses')->restrictOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('number');
            $table->string('token', 40)->unique();
            $table->string('title', 100);
            $table->string('student_name');
            $table->text('body');
            $table->date('issued_on');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'number']);
        });

        // The same starting points a new school gets.
        foreach (DB::table('institutions')->pluck('id') as $id) {
            foreach (CertificateTemplate::DEFAULTS as $title => $body) {
                DB::table('certificate_templates')->insert(['institution_id' => $id, 'title' => $title, 'body' => $body, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $this->eachPrincipal(fn (array $permissions) => [...$permissions, 'certificates.manage']);
    }

    public function down(): void
    {
        $this->eachPrincipal(fn (array $permissions) => array_diff($permissions, ['certificates.manage']));
        Schema::dropIfExists('certificates');
        Schema::dropIfExists('certificate_templates');
    }

    private function eachPrincipal(callable $change): void
    {
        foreach (DB::table('roles')->whereNotNull('institution_id')->where('name', 'Principal')->get(['id', 'permissions']) as $role) {
            $permissions = array_values(array_unique($change(json_decode($role->permissions ?? '[]', true))));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
