<?php

namespace Tests\Feature;

use App\AnnualReportStatus;
use App\AnnualReportType;
use App\Models\AnnualReport;
use App\Models\AnnualReportEvent;
use App\Models\Etablissement;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnualReportIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_filter_reports_by_establishment_and_arrondissement(): void
    {
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $matchingEstablishment = Etablissement::factory()->create([
            'arrondissement' => 'Baskuy',
        ]);
        $otherEstablishment = Etablissement::factory()->create([
            'arrondissement' => 'Bogodogo',
        ]);
        $matchingReport = $this->createReport($matchingEstablishment, $admin);
        $this->createReport($otherEstablishment, $admin);

        $this->actingAs($admin)
            ->getJson('/api/annual-reports?arrondissement=Baskuy')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingReport->id)
            ->assertJsonPath('data.0.etablissement.arrondissement', 'Baskuy');

        $this->getJson('/api/annual-reports?etablissement_id='.$otherEstablishment->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.etablissement.id', $otherEstablishment->id);
    }

    public function test_admin_can_order_reports_by_their_submission_time(): void
    {
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $firstReport = $this->createReport(Etablissement::factory()->create(), $admin);
        $secondReport = $this->createReport(Etablissement::factory()->create(), $admin);

        $this->recordSubmission($firstReport, $admin, '2026-11-01 09:00:00');
        $this->recordSubmission($secondReport, $admin, '2026-11-01 10:00:00');

        $this->actingAs($admin)
            ->getJson('/api/annual-reports?submission_order=asc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $firstReport->id)
            ->assertJsonPath('data.0.submitted_at', '2026-11-01T09:00:00.000000Z')
            ->assertJsonPath('data.1.id', $secondReport->id);
    }

    public function test_dse_and_dgss_lists_only_include_reports_in_their_workflow(): void
    {
        $dse = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $dgss = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDgss,
        ]);
        $reports = [];

        foreach (AnnualReportStatus::cases() as $status) {
            $report = $this->createReport(Etablissement::factory()->create(), $dse, $status);
            $reports[$status->value] = $report;
        }

        $this->actingAs($dse)
            ->getJson('/api/annual-reports')
            ->assertOk()
            ->assertJsonCount(5, 'data');

        $this->getJson('/api/annual-reports/'.$reports[AnnualReportStatus::Draft->value]->id)
            ->assertForbidden();
        $this->getJson('/api/annual-reports/'.$reports[AnnualReportStatus::ReturnedToAgent->value]->id)
            ->assertOk();

        $this->actingAs($dgss)
            ->getJson('/api/annual-reports')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->getJson('/api/annual-reports/'.$reports[AnnualReportStatus::SubmittedToDse->value]->id)
            ->assertForbidden();
        $this->getJson('/api/annual-reports/'.$reports[AnnualReportStatus::SubmittedToDgss->value]->id)
            ->assertOk();
        $this->getJson('/api/annual-reports/'.$reports[AnnualReportStatus::Approved->value]->id)
            ->assertOk();

        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $this->actingAs($superadmin)
            ->getJson('/api/annual-reports')
            ->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonFragment(['id' => $reports[AnnualReportStatus::Draft->value]->id]);
    }

    private function createReport(
        Etablissement $etablissement,
        User $creator,
        AnnualReportStatus $status = AnnualReportStatus::SubmittedToDse,
    ): AnnualReport {
        return AnnualReport::query()->create([
            'etablissement_id' => $etablissement->getKey(),
            'created_by' => $creator->getKey(),
            'school_year' => '2026-2027',
            'report_type' => AnnualReportType::Rentree,
            'form_version' => 1,
            'status' => $status,
            'data' => [],
        ]);
    }

    private function recordSubmission(AnnualReport $report, User $actor, string $submittedAt): void
    {
        $event = AnnualReportEvent::query()->create([
            'annual_report_id' => $report->getKey(),
            'actor_id' => $actor->getKey(),
            'action' => 'submitted_to_dse',
            'from_status' => AnnualReportStatus::Draft,
            'to_status' => AnnualReportStatus::SubmittedToDse,
        ]);

        AnnualReportEvent::query()
            ->whereKey($event->getKey())
            ->update(['created_at' => $submittedAt]);
    }
}
