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
        Schema::create('final_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('school_year', 9)->unique();
            $table->enum('status', [
                'draft',
                'submitted_to_dgss',
                'returned_to_dse',
                'approved',
            ])->default('draft');
            $table->unsignedSmallInteger('form_version')->default(1);
            $table->json('data');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'school_year']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('final_reports');
    }
};
