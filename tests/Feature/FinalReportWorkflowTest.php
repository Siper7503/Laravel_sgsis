<?php

namespace Tests\Feature;

use App\FinalReportDataValidator;
use App\FinalReportSections;
use App\Models\FinalReport;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinalReportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_dse_can_view_an_empty_final_report_template(): void
    {
        $dse = $this->createDse();

        $this->actingAs($dse)
            ->getJson('/api/final-reports/current')
            ->assertOk()
            ->assertJsonPath('data', null)
            ->assertJsonPath('template.school_year', FinalReportSections::SCHOOL_YEAR)
            ->assertJsonCount(12, 'template.ceb_rows')
            ->assertJsonCount(31, 'template.secondary_rows')
            ->assertJsonCount(30, 'template.exam_rows')
            ->assertJsonCount(3, 'template.bep_rows');
    }

    public function test_dse_can_create_and_update_a_final_report_draft(): void
    {
        $dse = $this->createDse();
        $partialData = [
            'primary_public' => ['ouaga_1' => ['schools' => 10]],
            'cep_with_free_province_rate' => 95.75,
        ];

        $created = $this->actingAs($dse)->postJson('/api/final-reports', [
            'data' => $partialData,
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.school_year', '2025-2026')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.data.primary_public.ouaga_1.schools', 10)
            ->assertJsonMissingPath('data.creator.email')
            ->assertJsonMissingPath('data.creator.session_version')
            ->assertJsonMissingPath('data.events.0.actor.email');

        $reportId = $created->json('data.id');

        $this->putJson('/api/final-reports/'.$reportId, [
            'data' => ['primary_public' => ['ouaga_1' => ['schools' => 15]]],
        ])
            ->assertOk()
            ->assertJsonPath('data.data.primary_public.ouaga_1.schools', 15)
            ->assertJsonPath('data.data.cep_with_free_province_rate', 95.75);

        $this->postJson('/api/final-reports', ['data' => $partialData])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('school_year');

        $this->assertDatabaseCount('final_reports', 1);
        $this->assertDatabaseCount('final_report_events', 2);
        $this->assertDatabaseHas('final_report_events', [
            'final_report_id' => $reportId,
            'actor_id' => $dse->id,
            'action' => 'draft_created',
        ]);
    }

    public function test_final_report_validation_rejects_unknown_rows_and_invalid_values(): void
    {
        $dse = $this->createDse();

        $this->actingAs($dse)->postJson('/api/final-reports', [
            'data' => [
                'primary_public' => [
                    'unknown_school' => ['schools' => 5],
                    'ouaga_1' => ['schools' => -2],
                ],
                'secondary' => [
                    'classes_open' => ['inconnu' => ['6e' => 1]],
                ],
                'cep_with_free_province_rate' => 120,
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'data.primary_public',
                'data.primary_public.ouaga_1.schools',
                'data.secondary.classes_open',
                'data.cep_with_free_province_rate',
            ]);

        $this->assertDatabaseCount('final_reports', 0);
    }

    public function test_dse_cannot_submit_an_incomplete_final_report(): void
    {
        $dse = $this->createDse();
        $reportId = $this->actingAs($dse)
            ->postJson('/api/final-reports', [
                'data' => ['primary_public' => ['ouaga_1' => ['schools' => 10]]],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->postJson('/api/final-reports/'.$reportId.'/submit')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('final_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
        $this->assertDatabaseMissing('final_report_events', [
            'final_report_id' => $reportId,
            'action' => 'submitted_to_dgss',
        ]);
    }

    public function test_dse_submission_and_dgss_approval_workflow(): void
    {
        $dse = $this->createDse();
        $dgss = $this->createDgss();
        $reportId = $this->actingAs($dse)
            ->postJson('/api/final-reports', [
                'data' => $this->completeReportData(),
            ])
            ->assertCreated()
            ->json('data.id');

        $this->postJson('/api/final-reports/'.$reportId.'/submit')
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_dgss');

        $this->assertNotNull(FinalReport::query()->findOrFail($reportId)->submitted_at);

        $this->actingAs($dgss)
            ->getJson('/api/final-reports/current')
            ->assertOk()
            ->assertJsonPath('data.id', $reportId)
            ->assertJsonPath('data.status', 'submitted_to_dgss')
            ->assertJsonPath('data.events.0.actor.name', $dse->name)
            ->assertJsonMissingPath('data.events.0.actor.email');

        $this->postJson('/api/final-reports/'.$reportId.'/dgss-review', [
            'decision' => 'approve',
            'comment' => 'Rapport conforme.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('final_report_events', [
            'final_report_id' => $reportId,
            'actor_id' => $dgss->id,
            'action' => 'approved_by_dgss',
            'from_status' => 'submitted_to_dgss',
            'to_status' => 'approved',
            'comment' => 'Rapport conforme.',
        ]);
    }

    public function test_dgss_return_requires_comment_and_dse_can_correct_and_resubmit(): void
    {
        $dse = $this->createDse();
        $dgss = $this->createDgss();
        $reportId = $this->actingAs($dse)
            ->postJson('/api/final-reports', [
                'data' => $this->completeReportData(),
            ])
            ->assertCreated()
            ->json('data.id');
        $this->postJson('/api/final-reports/'.$reportId.'/submit')->assertOk();

        $this->actingAs($dgss)
            ->postJson('/api/final-reports/'.$reportId.'/dgss-review', [
                'decision' => 'return',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('comment');

        $this->postJson('/api/final-reports/'.$reportId.'/dgss-review', [
            'decision' => 'return',
            'comment' => 'Corriger le nombre de classes à OUAGA 1.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'returned_to_dse');

        $this->actingAs($dse)
            ->putJson('/api/final-reports/'.$reportId, [
                'data' => ['primary_public' => ['ouaga_1' => ['classes' => 12]]],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'returned_to_dse')
            ->assertJsonPath('data.data.primary_public.ouaga_1.classes', 12);

        $this->postJson('/api/final-reports/'.$reportId.'/submit')
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_dgss');

        $this->assertDatabaseHas('final_report_events', [
            'final_report_id' => $reportId,
            'actor_id' => $dgss->id,
            'action' => 'returned_to_dse',
            'comment' => 'Corriger le nombre de classes à OUAGA 1.',
        ]);
    }

    public function test_dgss_cannot_see_a_dse_draft_before_submission(): void
    {
        $dse = $this->createDse();
        $dgss = $this->createDgss();
        $reportId = $this->actingAs($dse)
            ->postJson('/api/final-reports', [
                'data' => ['primary_public' => ['ouaga_1' => ['schools' => 10]]],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($dgss)
            ->getJson('/api/final-reports/current')
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->actingAs($dgss)
            ->getJson('/api/final-reports/'.$reportId)
            ->assertForbidden();
    }

    public function test_dse_cannot_modify_or_submit_after_transmission(): void
    {
        $dse = $this->createDse();
        $reportId = $this->actingAs($dse)
            ->postJson('/api/final-reports', [
                'data' => $this->completeReportData(),
            ])
            ->assertCreated()
            ->json('data.id');
        $this->postJson('/api/final-reports/'.$reportId.'/submit')->assertOk();

        $this->putJson('/api/final-reports/'.$reportId, [
            'data' => ['primary_public' => ['ouaga_1' => ['schools' => 3]]],
        ])->assertForbidden();

        $this->postJson('/api/final-reports/'.$reportId.'/submit')
            ->assertForbidden();

        $this->postJson('/api/final-reports/'.$reportId.'/dgss-review', [
            'decision' => 'approve',
        ])->assertForbidden();
    }

    public function test_dgss_and_superadmin_cannot_edit_or_submit_final_reports(): void
    {
        $dse = $this->createDse();
        $dgss = $this->createDgss();
        $superadmin = $this->createSuperadmin();
        $reportId = $this->actingAs($dse)
            ->postJson('/api/final-reports', [
                'data' => $this->completeReportData(),
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($dgss)
            ->postJson('/api/final-reports', [
                'data' => $this->completeReportData(),
            ])
            ->assertForbidden();

        $this->actingAs($dgss)
            ->putJson('/api/final-reports/'.$reportId, [
                'data' => ['primary_public' => ['ouaga_1' => ['schools' => 3]]],
            ])
            ->assertForbidden();

        $this->actingAs($dgss)
            ->postJson('/api/final-reports/'.$reportId.'/submit')
            ->assertForbidden();

        $this->actingAs($superadmin)
            ->getJson('/api/final-reports/current')
            ->assertOk()
            ->assertJsonPath('data.id', $reportId);

        $this->actingAs($superadmin)
            ->postJson('/api/final-reports', [
                'data' => $this->completeReportData(),
            ])
            ->assertForbidden();

        $this->actingAs($superadmin)
            ->putJson('/api/final-reports/'.$reportId, [
                'data' => ['primary_public' => ['ouaga_1' => ['schools' => 3]]],
            ])
            ->assertForbidden();
    }

    public function test_agents_and_usagers_cannot_access_final_report_endpoints(): void
    {
        $dse = $this->createDse();
        $reportId = $this->actingAs($dse)
            ->postJson('/api/final-reports', [
                'data' => $this->completeReportData(),
            ])
            ->assertCreated()
            ->json('data.id');
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $usager = User::factory()->create();

        $this->actingAs($agent)
            ->getJson('/api/final-reports/current')
            ->assertForbidden();

        $this->actingAs($agent)
            ->getJson('/api/final-reports/'.$reportId)
            ->assertForbidden();

        $this->actingAs($usager)
            ->getJson('/api/final-reports/current')
            ->assertForbidden();
    }

    public function test_approved_final_report_cannot_be_modified_or_reviewed_again(): void
    {
        $dse = $this->createDse();
        $dgss = $this->createDgss();
        $reportId = $this->actingAs($dse)
            ->postJson('/api/final-reports', [
                'data' => $this->completeReportData(),
            ])
            ->assertCreated()
            ->json('data.id');
        $this->postJson('/api/final-reports/'.$reportId.'/submit')->assertOk();

        $this->actingAs($dgss)
            ->postJson('/api/final-reports/'.$reportId.'/dgss-review', [
                'decision' => 'approve',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->actingAs($dse)
            ->putJson('/api/final-reports/'.$reportId, [
                'data' => ['primary_public' => ['ouaga_1' => ['schools' => 3]]],
            ])
            ->assertForbidden();

        $this->actingAs($dse)
            ->postJson('/api/final-reports/'.$reportId.'/submit')
            ->assertForbidden();

        $this->actingAs($dgss)
            ->postJson('/api/final-reports/'.$reportId.'/dgss-review', [
                'decision' => 'approve',
            ])
            ->assertForbidden();
    }

    private function createDse(): User
    {
        return User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
    }

    private function createDgss(): User
    {
        return User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDgss,
        ]);
    }

    private function createSuperadmin(): User
    {
        return User::factory()->withTwoFactor()->create([
            'role' => UserRole::Superadmin,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function completeReportData(): array
    {
        $data = [];

        foreach (FinalReportDataValidator::numericPaths() as $path) {
            data_set($data, $path, 1);
        }

        $data['cep_with_free_province_rate'] = 95.75;
        $data['cep_without_free_province_rate'] = 96.40;

        return $data;
    }
}
