<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('user_access_events', function (Blueprint $table): void {
            $table->unsignedBigInteger('actor_id')->nullable()->change();
            $table->string('actor_type', 20)->default('user');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('user_access_events')->whereNull('actor_id')->exists()) {
            throw new RuntimeException(
                'Cannot restore a required audit actor while console-originated access events exist.',
            );
        }

        Schema::table('user_access_events', function (Blueprint $table): void {
            $table->dropColumn('actor_type');
            $table->unsignedBigInteger('actor_id')->nullable(false)->change();
        });
    }
};
