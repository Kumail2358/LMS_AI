<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Young children and many parents have no email. They get a record, but cannot sign in until one is added.
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });

        Schema::table('students', function (Blueprint $table) {
            $table->string('b_form_number', 20)->nullable();
        });

        // Parents are matched by phone, so numbers must be written one way.
        DB::table('users')->whereNotNull('phone')->orderBy('id')->each(
            fn ($user) => DB::table('users')->where('id', $user->id)->update(['phone' => Phone::normalise($user->phone)])
        );
    }

    // Emails stay nullable: making them required again would fail as soon as one is empty.
    public function down(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn('b_form_number'));
    }
};
