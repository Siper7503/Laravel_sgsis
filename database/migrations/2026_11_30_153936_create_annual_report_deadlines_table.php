<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('annual_report_deadlines', function (Blueprint $table) {
            $table->id();
            $table->string('school_year', 9);
            $table->enum('report_type', ['rentree', 'sortie']);
            $table->enum('agent_function_scope', ['all_agents', 'proviseur', 'directeur_ecole']);
            $table->timestampTz('due_at');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_submission_reopened')->default(false);
            $table->timestampTz('submission_reopened_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('submission_reopened_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(
                ['school_year', 'report_type', 'agent_function_scope'],
                'annual_report_deadlines_year_type_scope_unique',
            );
            $table->index(['is_active', 'school_year', 'report_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('annual_report_deadlines');
    }
};
