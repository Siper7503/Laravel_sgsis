<?php

namespace Tests\Feature;

use App\AnnualReportStatus;
use App\AnnualReportType;
use App\Models\AnnualReport;
use App\Models\Etablissement;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnualReportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_admin_can_download_an_approved_report_as_pdf(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $report = $this->createReport($admin, AnnualReportStatus::Approved);

        $this->actingAs($admin)
            ->get(route('annual-reports.export.pdf', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('rapport-rentree-2026-2027-ETB-001.pdf');
    }

    public function test_authorized_admin_can_download_an_approved_report_as_word_document(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $report = $this->createReport($admin, AnnualReportStatus::Approved);

        $this->actingAs($admin)
            ->get(route('annual-reports.export.word', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->assertDownload('rapport-rentree-2026-2027-ETB-001.docx');
    }

    public function test_authorized_admin_can_download_an_approved_report_as_excel_workbook(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $report = $this->createReport($admin, AnnualReportStatus::Approved);

        $this->actingAs($admin)
            ->get(route('annual-reports.export.excel', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertDownload('rapport-rentree-2026-2027-ETB-001.xlsx');
    }

    public function test_draft_report_cannot_be_exported(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Superadmin,
        ]);
        $report = $this->createReport($admin, AnnualReportStatus::Draft);

        $this->actingAs($admin)
            ->get(route('annual-reports.export.pdf', $report))
            ->assertNotFound();
    }

    public function test_guest_cannot_download_an_approved_report(): void
    {
        $creator = User::factory()->create(['role' => UserRole::Superadmin]);
        $report = $this->createReport($creator, AnnualReportStatus::Approved);

        $this->get(route('annual-reports.export.pdf', $report))
            ->assertUnauthorized();
    }

    public function test_agent_cannot_export_an_approved_report_for_unassigned_establishment(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $report = $this->createReport($agent, AnnualReportStatus::Approved);

        $this->actingAs($agent)
            ->get(route('annual-reports.export.pdf', $report))
            ->assertNotFound();
    }

    private function createReport(User $creator, AnnualReportStatus $status): AnnualReport
    {
        return AnnualReport::query()->create([
            'etablissement_id' => Etablissement::factory()->create([
                'code' => 'ETB-001',
                'type' => 'secondaire',
            ])->id,
            'created_by' => $creator->id,
            'school_year' => '2026-2027',
            'report_type' => AnnualReportType::Rentree,
            'status' => $status,
            'data' => [
                'identification' => ['administrative_code' => 'ETB-001'],
            ],
        ]);
    }
}
