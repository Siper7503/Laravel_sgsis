<?php

namespace Tests\Feature;

use App\AnnualReportStatus;
use App\EtablissementType;
use App\Models\AnnualReport;
use App\Models\AnnualReportDeadline;
use App\Models\Etablissement;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AnnualReportDeadlineTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_reopen_an_overdue_submission_section(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(18, 0));
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);

        $deadline = $this->actingAs($admin)->postJson('/api/annual-report-deadlines', [
            'school_year' => '2026-2027',
            'report_type' => 'rentree',
            'agent_function_scope' => 'proviseur',
            'due_at' => '2026-12-01T17:00',
            'is_active' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.is_submission_reopened', false)
            ->json('data');

        $this->assertDatabaseHas('annual_report_deadlines', [
            'id' => $deadline['id'],
            'created_by' => $admin->id,
            'is_submission_reopened' => false,
        ]);

        $this->patchJson('/api/annual-report-deadlines/'.$deadline['id'], [
            'is_submission_reopened' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_submission_reopened', true);

        $this->assertDatabaseHas('annual_report_deadlines', [
            'id' => $deadline['id'],
            'is_submission_reopened' => true,
            'submission_reopened_by' => $admin->id,
        ]);

        $this->getJson('/api/annual-report-deadlines/'.$deadline['id'])
            ->assertOk()
            ->assertJsonPath('events.0.action', 'created')
            ->assertJsonPath('events.1.action', 'submission_reopened')
            ->assertJsonPath('events.1.actor.id', $admin->id)
            ->assertJsonPath('events.1.changes.is_submission_reopened.from', false)
            ->assertJsonPath('events.1.changes.is_submission_reopened.to', true);

        $this->assertDatabaseCount('annual_report_deadline_events', 2);

        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);

        $this->actingAs($agent)
            ->getJson('/api/annual-report-deadlines/current?school_year=2026-2027&report_type=rentree')
            ->assertOk()
            ->assertJsonPath('data.id', $deadline['id'])
            ->assertJsonPath('is_overdue', true)
            ->assertJsonPath('is_submission_open', true);

        $this->getJson('/api/annual-report-deadlines/'.$deadline['id'])
            ->assertOk()
            ->assertJsonMissingPath('events');
    }

    public function test_function_specific_deadline_takes_precedence_over_general_deadline(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(18, 0));
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $generalDeadline = AnnualReportDeadline::factory()->create([
            'school_year' => '2026-2027',
            'report_type' => 'sortie',
            'agent_function_scope' => 'all_agents',
            'due_at' => '2026-12-01 17:00:00',
            'is_submission_reopened' => false,
        ]);
        $specificDeadline = AnnualReportDeadline::factory()->create([
            'school_year' => '2026-2027',
            'report_type' => 'sortie',
            'agent_function_scope' => 'directeur_ecole',
            'due_at' => '2026-12-02 17:00:00',
            'is_submission_reopened' => false,
        ]);

        $this->actingAs($admin)
            ->getJson('/api/annual-report-deadlines/current?school_year=2026-2027&report_type=sortie&agent_function_scope=directeur_ecole')
            ->assertOk()
            ->assertJsonPath('data.id', $specificDeadline->id)
            ->assertJsonPath('data.agent_function_scope', 'directeur_ecole')
            ->assertJsonPath('is_overdue', false)
            ->assertJsonPath('is_submission_open', true);

        $this->assertNotSame($generalDeadline->id, $specificDeadline->id);
    }

    public function test_submission_section_is_closed_when_no_active_deadline_exists(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create([
            'type' => EtablissementType::Secondaire,
        ]);
        $agent->etablissements()->attach($etablissement);
        $report = $this->createReport($agent, $etablissement, AnnualReportStatus::Draft);

        $this->actingAs($agent)
            ->getJson('/api/annual-report-deadlines/current?school_year=2026-2027&report_type=rentree')
            ->assertOk()
            ->assertJsonPath('data', null)
            ->assertJsonPath('is_overdue', false)
            ->assertJsonPath('is_submission_open', false);

        $this->postJson('/api/annual-reports/'.$report->id.'/submit')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('deadline')
            ->assertJsonPath(
                'errors.deadline.0',
                'La section de dépôt n’est pas activée pour cette année scolaire et ce type de rapport. Contactez un administrateur.',
            );

        $this->assertDatabaseHas('annual_reports', [
            'id' => $report->id,
            'status' => AnnualReportStatus::Draft->value,
        ]);
    }

    public function test_inactive_deadline_does_not_allow_report_submission(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create([
            'type' => EtablissementType::Secondaire,
        ]);
        $agent->etablissements()->attach($etablissement);
        AnnualReportDeadline::factory()->create([
            'school_year' => '2026-2027',
            'report_type' => 'rentree',
            'agent_function_scope' => 'proviseur',
            'is_active' => false,
        ]);
        $report = $this->createReport($agent, $etablissement, AnnualReportStatus::Draft);

        $this->actingAs($agent)
            ->postJson('/api/annual-reports/'.$report->id.'/submit')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('deadline')
            ->assertJsonPath(
                'errors.deadline.0',
                'La section de dépôt n’est pas activée pour cette année scolaire et ce type de rapport. Contactez un administrateur.',
            );

        $this->assertDatabaseHas('annual_reports', [
            'id' => $report->id,
            'status' => AnnualReportStatus::Draft->value,
        ]);
    }

    public function test_overdue_deadline_blocks_new_agent_submission(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(18, 0));
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create([
            'type' => EtablissementType::Secondaire,
        ]);
        $agent->etablissements()->attach($etablissement);
        AnnualReportDeadline::factory()->create([
            'school_year' => '2026-2027',
            'report_type' => 'rentree',
            'agent_function_scope' => 'proviseur',
            'due_at' => '2026-12-01 17:00:00',
        ]);
        $report = $this->createReport($agent, $etablissement, AnnualReportStatus::Draft);

        $this->actingAs($agent)
            ->postJson('/api/annual-reports/'.$report->id.'/submit')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('deadline')
            ->assertJsonPath('errors.deadline.0', 'La section de dépôt est fermée depuis le 01/12/2026 à 17:00. Contactez un administrateur pour sa réouverture.');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $report->id,
            'status' => AnnualReportStatus::Draft->value,
        ]);
    }

    public function test_exact_deadline_is_not_treated_as_overdue(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(17, 0));
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create([
            'type' => EtablissementType::Secondaire,
        ]);
        $agent->etablissements()->attach($etablissement);
        AnnualReportDeadline::factory()->create([
            'school_year' => '2026-2027',
            'report_type' => 'rentree',
            'agent_function_scope' => 'proviseur',
            'due_at' => '2026-12-01 17:00:00',
        ]);
        $report = $this->createReport($agent, $etablissement, AnnualReportStatus::Draft);

        $this->actingAs($agent)
            ->postJson('/api/annual-reports/'.$report->id.'/submit')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data')
            ->assertJsonMissingPath('errors.deadline');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $report->id,
            'status' => AnnualReportStatus::Draft->value,
        ]);
    }

    public function test_agent_receives_general_deadline_when_no_function_specific_deadline_exists(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(16, 0));
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $deadline = AnnualReportDeadline::factory()->create([
            'school_year' => '2026-2027',
            'report_type' => 'sortie',
            'agent_function_scope' => 'all_agents',
            'due_at' => '2026-12-01 17:00:00',
        ]);

        $this->actingAs($agent)
            ->getJson('/api/annual-report-deadlines/current?school_year=2026-2027&report_type=sortie')
            ->assertOk()
            ->assertJsonPath('data.id', $deadline->id)
            ->assertJsonPath('data.agent_function_scope', 'all_agents')
            ->assertJsonPath('is_submission_open', true);
    }

    public function test_overdue_deadline_blocks_a_report_returned_for_correction_if_never_submitted_on_time(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(18, 0));
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create([
            'type' => EtablissementType::Secondaire,
        ]);
        $agent->etablissements()->attach($etablissement);
        AnnualReportDeadline::factory()->create([
            'school_year' => '2026-2027',
            'report_type' => 'rentree',
            'agent_function_scope' => 'proviseur',
            'due_at' => '2026-12-01 17:00:00',
        ]);
        $report = $this->createReport($agent, $etablissement, AnnualReportStatus::ReturnedToAgent);

        $this->actingAs($agent)
            ->postJson('/api/annual-reports/'.$report->id.'/submit')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('deadline');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $report->id,
            'status' => AnnualReportStatus::ReturnedToAgent->value,
        ]);
    }

    public function test_report_submitted_on_time_can_be_resubmitted_after_deadline_when_returned_for_correction(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(18, 0));
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create([
            'type' => EtablissementType::Secondaire,
        ]);
        $agent->etablissements()->attach($etablissement);
        AnnualReportDeadline::factory()->create([
            'school_year' => '2026-2027',
            'report_type' => 'rentree',
            'agent_function_scope' => 'proviseur',
            'due_at' => '2026-12-01 17:00:00',
        ]);
        $report = $this->createReport($agent, $etablissement, AnnualReportStatus::ReturnedToAgent);
        $submissionEvent = $report->events()->create([
            'actor_id' => $agent->id,
            'action' => 'submitted_to_dse',
            'from_status' => AnnualReportStatus::Draft,
            'to_status' => AnnualReportStatus::SubmittedToDse,
        ]);
        $submissionEvent->forceFill(['created_at' => now()->setTime(16, 59)])->save();

        $this->actingAs($agent)
            ->postJson('/api/annual-reports/'.$report->id.'/submit')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data')
            ->assertJsonMissingPath('errors.deadline');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $report->id,
            'status' => AnnualReportStatus::ReturnedToAgent->value,
        ]);
    }

    #[DataProvider('rolesThatCannotManageDeadlines')]
    public function test_non_admin_roles_cannot_create_deadlines(UserRole $role, ?UserFunction $function): void
    {
        $user = User::factory()->create([
            'role' => $role,
            'organizational_function' => $function,
        ]);

        $this->actingAs($user)
            ->postJson('/api/annual-report-deadlines', [
                'school_year' => '2026-2027',
                'report_type' => 'rentree',
                'agent_function_scope' => 'all_agents',
                'due_at' => '2026-12-01T17:00',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('annual_report_deadlines', 0);
    }

    /**
     * @return array<string, array{UserRole, UserFunction|null}>
     */
    public static function rolesThatCannotManageDeadlines(): array
    {
        return [
            'agent' => [UserRole::Agent, UserFunction::Proviseur],
            'usager' => [UserRole::Usager, null],
        ];
    }

    private function createReport(
        User $agent,
        Etablissement $etablissement,
        AnnualReportStatus $status,
    ): AnnualReport {
        return AnnualReport::query()->create([
            'etablissement_id' => $etablissement->id,
            'created_by' => $agent->id,
            'school_year' => '2026-2027',
            'report_type' => 'rentree',
            'status' => $status,
            'form_version' => 1,
            'data' => [],
        ]);
    }
}
