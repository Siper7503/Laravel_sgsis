<?php

namespace Tests\Feature;

use App\AccountRecoveryStatus;
use App\AnnualReportType;
use App\Models\AccountRecoveryRequest;
use App\Models\AnnualReport;
use App\Models\Etablissement;
use App\Models\TwoFactorRecoveryRequest;
use App\Models\User;
use App\TwoFactorRecoveryStatus;
use App\UserFunction;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Tests\TestCase;

class DashboardSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_summary_contains_establishment_report_and_account_counts(): void
    {
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $primary = Etablissement::factory()->create([
            'type' => 'primaire',
            'actif' => true,
        ]);
        $secondary = Etablissement::factory()->create([
            'type' => 'secondaire',
            'actif' => false,
        ]);
        User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
            'is_active' => false,
        ]);
        User::factory()->create([
            'role' => UserRole::Usager,
            'is_active' => true,
        ]);
        $this->createReport($primary, $admin, AnnualReportType::Rentree);
        $this->createReport($secondary, $admin, AnnualReportType::Sortie);

        $this->actingAs($admin)
            ->getJson('/api/dashboard-summary')
            ->assertOk()
            ->assertJsonPath('data.etablissements.total', 2)
            ->assertJsonPath('data.etablissements.actifs', 1)
            ->assertJsonPath('data.etablissements.inactifs', 1)
            ->assertJsonPath('data.rapports_annuels.total', 2)
            ->assertJsonPath('data.rapports_annuels.par_type.rentree', 1)
            ->assertJsonPath('data.rapports_annuels.par_type.sortie', 1)
            ->assertJsonPath('data.utilisateurs.total', 3)
            ->assertJsonPath('data.utilisateurs.actifs', 2)
            ->assertJsonPath('data.utilisateurs.inactifs', 1)
            ->assertJsonMissingPath('data.recuperations');
    }

    public function test_agent_summary_only_counts_assigned_establishments_and_reports(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $assignedEstablishment = Etablissement::factory()->create([
            'type' => 'secondaire',
            'actif' => true,
        ]);
        $unassignedEstablishment = Etablissement::factory()->create([
            'type' => 'secondaire',
        ]);
        $assignedEstablishment->agents()->attach($agent);
        $this->createReport($assignedEstablishment, $agent, AnnualReportType::Rentree);
        $this->createReport($unassignedEstablishment, $agent, AnnualReportType::Sortie);

        $this->actingAs($agent)
            ->getJson('/api/dashboard-summary')
            ->assertOk()
            ->assertJsonPath('data.etablissements.total', 1)
            ->assertJsonPath('data.rapports_annuels.total', 1)
            ->assertJsonPath('data.rapports_annuels.par_type.rentree', 1)
            ->assertJsonPath('data.rapports_annuels.par_type.sortie', 0)
            ->assertJsonMissingPath('data.utilisateurs')
            ->assertJsonMissingPath('data.recuperations');
    }

    public function test_superadmin_summary_counts_active_pending_recovery_requests(): void
    {
        $this->freezeTime();
        $superadmin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Superadmin,
        ]);
        AccountRecoveryRequest::factory()->create();
        AccountRecoveryRequest::factory()->create([
            'status' => AccountRecoveryStatus::PendingReview,
            'expires_at' => now()->subSecond(),
        ]);
        TwoFactorRecoveryRequest::factory()->create();
        TwoFactorRecoveryRequest::factory()->create([
            'status' => TwoFactorRecoveryStatus::AwaitingConfirmation,
        ]);
        TwoFactorRecoveryRequest::factory()->create([
            'status' => TwoFactorRecoveryStatus::PendingReview,
            'expires_at' => now()->subSecond(),
        ]);

        $this->actingAs($superadmin)
            ->getJson('/api/dashboard-summary')
            ->assertOk()
            ->assertJsonPath('data.recuperations.comptes', 1)
            ->assertJsonPath('data.recuperations.double_authentification', 1)
            ->assertJsonPath('data.recuperations.total', 2);
    }

    public function test_users_without_report_access_cannot_view_dashboard_summary(): void
    {
        $usager = User::factory()->create(['role' => UserRole::Usager]);

        $this->actingAs($usager)
            ->getJson('/api/dashboard-summary')
            ->assertForbidden();
    }

    public function test_admin_without_an_organizational_function_cannot_view_dashboard_summary(): void
    {
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
        ]);

        $this->actingAs($admin)
            ->getJson('/api/dashboard-summary')
            ->assertForbidden();
    }

    public function test_browser_session_can_load_dashboard_summary_from_the_stateful_api(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);

        $this->assertContains(
            EnsureFrontendRequestsAreStateful::class,
            app('router')->getMiddlewareGroups()['api'],
        );

        $this->withHeader('Origin', config('app.url'))
            ->post(route('login.store'), [
                'email' => $agent->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('dashboard', absolute: false));

        Auth::forgetGuards();

        $this->getJson('/api/dashboard-summary')
            ->assertOk()
            ->assertJsonPath('data.etablissements.total', 0);
    }

    public function test_guests_cannot_view_dashboard_summary(): void
    {
        $this->getJson('/api/dashboard-summary')
            ->assertUnauthorized();
    }

    private function createReport(
        Etablissement $etablissement,
        User $creator,
        AnnualReportType $reportType,
    ): AnnualReport {
        return AnnualReport::query()->create([
            'etablissement_id' => $etablissement->getKey(),
            'created_by' => $creator->getKey(),
            'school_year' => '2026-2027',
            'report_type' => $reportType,
            'form_version' => 1,
            'status' => 'draft',
            'data' => [],
        ]);
    }
}
