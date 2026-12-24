<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Every message that leaves the app, waiting or sent.
        Schema::create('message_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained('campuses')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 20);
            $table->string('address')->nullable();
            $table->string('title');
            $table->text('body');
            $table->string('status', 10)->default('queued');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error')->nullable();
            $table->timestamp('send_after')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'send_after']);
            $table->index(['institution_id', 'id']);
        });

        Schema::table('institutions', fn (Blueprint $table) => $table->json('alert_channels')->nullable());

        $this->eachPrincipal(fn (array $permissions) => [...$permissions, 'messages.manage']);
    }

    public function down(): void
    {
        $this->eachPrincipal(fn (array $permissions) => array_diff($permissions, ['messages.manage']));
        Schema::table('institutions', fn (Blueprint $table) => $table->dropColumn('alert_channels'));
        Schema::dropIfExists('message_deliveries');
    }

    private function eachPrincipal(callable $change): void
    {
        foreach (DB::table('roles')->whereNotNull('institution_id')->where('name', 'Principal')->get(['id', 'permissions']) as $role) {
            $permissions = array_values(array_unique($change(json_decode($role->permissions ?? '[]', true))));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
