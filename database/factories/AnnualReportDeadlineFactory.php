<?php

namespace Database\Factories;

use App\Models\AnnualReportDeadline;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnnualReportDeadline>
 */
class AnnualReportDeadlineFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_year' => '2026-2027',
            'report_type' => 'rentree',
            'agent_function_scope' => 'all_agents',
            'due_at' => now()->addWeek(),
            'is_active' => true,
            'is_submission_reopened' => false,
            'created_by' => User::factory(),
            'updated_by' => User::factory(),
        ];
    }
}
