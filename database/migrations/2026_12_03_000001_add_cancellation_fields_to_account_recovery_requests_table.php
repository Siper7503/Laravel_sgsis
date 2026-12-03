<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_recovery_requests', function (Blueprint $table) {
            $table->foreignId('cancelled_by')->nullable()->after('review_comment')->constrained('users')->restrictOnDelete();
            $table->timestampTz('cancelled_at')->nullable()->after('cancelled_by');
            $table->text('cancellation_comment')->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('account_recovery_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancelled_at', 'cancellation_comment']);
        });
    }
};
