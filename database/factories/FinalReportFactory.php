<?php

namespace Database\Factories;

use App\FinalReportSections;
use App\FinalReportStatus;
use App\Models\FinalReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinalReport>
 */
class FinalReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'created_by' => UserFactory::new(),
            'school_year' => FinalReportSections::SCHOOL_YEAR,
            'status' => FinalReportStatus::Draft,
            'form_version' => 1,
            'data' => [],
            'submitted_at' => null,
        ];
    }
}
