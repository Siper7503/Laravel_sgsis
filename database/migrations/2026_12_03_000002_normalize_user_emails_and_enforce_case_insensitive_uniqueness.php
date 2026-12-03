<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasCaseInsensitiveDuplicates = DB::table('users')
            ->selectRaw('LOWER(email)')
            ->groupByRaw('LOWER(email)')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasCaseInsensitiveDuplicates) {
            throw new RuntimeException(
                'Cannot normalize user emails: resolve case-insensitive duplicate addresses before rerunning this migration.',
            );
        }

        DB::statement('UPDATE users SET email = LOWER(email) WHERE email <> LOWER(email)');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_email_unique');
        });

        DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (LOWER(email))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX users_email_lower_unique');

        Schema::table('users', function (Blueprint $table): void {
            $table->unique('email');
        });
    }
};
