<?php

namespace Tests\Feature;

use App\AnnualReportSections;
use App\AnnualReportStatus;
use App\AnnualReportType;
use App\EtablissementType;
use App\Models\AnnualReport;
use App\Models\AnnualReportDeadline;
use App\Models\Etablissement;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AnnualReportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_can_create_and_update_one_rentree_report_per_school_year(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();

        $created = $this->actingAs($agent)->postJson(
            '/api/etablissements/'.$etablissement->id.'/annual-reports',
            [
                'school_year' => '2026-2027',
                'data' => $data,
            ],
        );

        $created->assertCreated()
            ->assertJsonPath('data.report_type', 'rentree')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.data.identification.administrative_code', 'ETB-001')
            ->assertJsonMissingPath('data.creator.email')
            ->assertJsonMissingPath('data.creator.session_version')
            ->assertJsonMissingPath('data.events.0.actor.email');

        $report = AnnualReport::query()->firstOrFail();
        $this->assertDatabaseHas('annual_reports', [
            'id' => $report->id,
            'etablissement_id' => $etablissement->id,
            'school_year' => '2026-2027',
            'report_type' => 'rentree',
            'status' => 'draft',
        ]);
        $this->assertDatabaseHas('annual_report_events', [
            'annual_report_id' => $report->id,
            'actor_id' => $agent->id,
            'action' => 'draft_created',
        ]);

        $data['identification']['administrative_code'] = 'ETB-002';
        $this->putJson('/api/annual-reports/'.$report->id, ['data' => $data])
            ->assertOk()
            ->assertJsonPath('data.data.identification.administrative_code', 'ETB-002');

        $this->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
            'school_year' => '2026-2027',
            'data' => $data,
        ])->assertUnprocessable();

        $this->assertDatabaseCount('annual_reports', 1);
        $this->assertDatabaseCount('annual_report_events', 2);
    }

    public function test_partial_draft_update_preserves_sections_not_in_the_request(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();

        $report = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertCreated()
            ->json('data');

        $changedIdentification = $data['identification'];
        $changedIdentification['administrative_code'] = 'ETB-UPDATED';

        $this->putJson('/api/annual-reports/'.$report['id'], [
            'data' => ['identification' => $changedIdentification],
        ])
            ->assertOk()
            ->assertJsonPath('data.data.identification.administrative_code', 'ETB-UPDATED')
            ->assertJsonPath('data.data.effectifs_eleves', $data['effectifs_eleves']);

        $this->assertSame(
            $data['effectifs_eleves'],
            AnnualReport::query()->findOrFail($report['id'])->data['effectifs_eleves'],
        );
    }

    public function test_partial_draft_update_preserves_nested_fields_and_replaces_lists(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => EtablissementType::Primaire]);
        $agent->etablissements()->attach($etablissement);
        $initialData = $this->primaryReportData();

        $report = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $initialData,
            ])
            ->assertCreated()
            ->json('data');

        $updatedLevels = [[
            'niveau' => 'CE1',
            'classes_pedagogiques' => 2,
            'filles' => 12,
            'garcons' => 15,
            'salles_classe' => 1,
        ]];
        $updatedEdiLevels = [];

        $this->putJson('/api/annual-reports/'.$report['id'], [
            'data' => [
                'localisation' => ['province' => 'Passore'],
                'effectifs_eleves' => ['niveaux' => $updatedLevels],
                'effectifs_edi' => ['niveaux' => $updatedEdiLevels],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.data.localisation.region', 'Centre')
            ->assertJsonPath('data.data.localisation.province', 'Passore')
            ->assertJsonPath('data.data.effectifs_eleves.niveaux', $updatedLevels)
            ->assertJsonPath('data.data.effectifs_eleves.infrastructures', $initialData['effectifs_eleves']['infrastructures'])
            ->assertJsonPath('data.data.effectifs_edi.niveaux', $updatedEdiLevels);

        $savedData = AnnualReport::query()->findOrFail($report['id'])->data;

        $this->assertSame($updatedLevels, $savedData['effectifs_eleves']['niveaux']);
        $this->assertSame($initialData['effectifs_eleves']['infrastructures'], $savedData['effectifs_eleves']['infrastructures']);
        $this->assertSame($updatedEdiLevels, $savedData['effectifs_edi']['niveaux']);
    }

    public function test_agent_can_create_one_rentree_and_one_sortie_report_for_the_same_school_year(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $this->completeReportData(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.report_type', 'rentree');

        $this->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
            'report_type' => 'sortie',
            'school_year' => '2026-2027',
            'data' => $this->completeReportData(AnnualReportType::Sortie),
        ])
            ->assertCreated()
            ->assertJsonPath('data.report_type', 'sortie')
            ->assertJsonPath('data.data.resultats_examens.examens.0.presentes.filles', 45);

        $this->assertDatabaseCount('annual_reports', 2);
    }

    public function test_agent_cannot_create_a_report_for_non_consecutive_school_years(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2029',
                'data' => $this->completeReportData(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('school_year');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_secondary_sortie_draft_rejects_duplicate_exam_names_case_insensitively(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'report_type' => 'sortie',
                'school_year' => '2026-2027',
                'data' => [
                    'resultats_examens' => [
                        'examens' => [
                            [
                                'examen' => 'BEPC',
                                'presentes' => ['filles' => 10, 'garcons' => 12],
                                'admis' => ['filles' => 8, 'garcons' => 9],
                            ],
                            [
                                'examen' => 'bepc',
                                'presentes' => ['filles' => 2, 'garcons' => 3],
                                'admis' => ['filles' => 1, 'garcons' => 2],
                            ],
                        ],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.resultats_examens.examens.1.examen');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_primary_draft_accepts_only_relevant_preparation_activities(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['preparation_rentree'] = [
            'activites' => [
                'rencontre_autorites' => [
                    'realisee' => true,
                    'date_periode' => 'Septembre 2026',
                    'observations' => null,
                ],
            ],
            'autres' => [],
        ];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.preparation_rentree.activites.rencontre_autorites.realisee', true);
    }

    public function test_primary_draft_accepts_effective_course_start_date(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['deroulement_rentree'] = ['date_debut_effectif_cours' => '2026-10-01'];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.deroulement_rentree.date_debut_effectif_cours', '2026-10-01');
    }

    public function test_complete_primary_rentree_can_be_submitted_to_dse(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire', 'statut' => 'public']);
        $agent->etablissements()->attach($etablissement);
        $report = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $this->completePrimaryReportData(),
            ])
            ->assertCreated()
            ->json('data');

        $this->submitReport((int) $report['id'])
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_dse');
    }

    public function test_complete_primary_sortie_requires_and_submits_cep_results(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire', 'statut' => 'public']);
        $agent->etablissements()->attach($etablissement);
        $report = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'report_type' => 'sortie',
                'school_year' => '2026-2027',
                'data' => $this->completePrimaryReportData(AnnualReportType::Sortie),
            ])
            ->assertCreated()
            ->json('data');

        $this->submitReport((int) $report['id'])
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_dse');
    }

    public function test_secondary_report_cannot_be_submitted_without_a_timetable_for_every_class(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        array_pop($reportData['organisation_pedagogique']['emplois_du_temps']);

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
        $this->assertDatabaseCount('annual_report_events', 1);
    }

    public function test_secondary_report_timetable_must_match_its_enrollment_series(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['organisation_pedagogique']['emplois_du_temps'][4]['serie'] = 'C';

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_secondary_report_cannot_be_submitted_with_an_empty_class_timetable(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['organisation_pedagogique']['emplois_du_temps'][0]['grille'] = [];

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_secondary_report_requires_all_eight_governance_instance_answers(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        array_pop($reportData['organes_gestion']['instances']);

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_secondary_report_requires_a_reason_when_a_governance_instance_does_not_exist(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        unset($reportData['organes_gestion']['instances'][1]['motif_absence']);

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_secondary_report_rejects_a_structure_composition_with_an_incomplete_member(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        unset($reportData['organes_gestion']['structures'][0]['membres'][0]['contact']);

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_secondary_report_requires_identification_and_general_information_to_be_submitted(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['identification'] = [];
        $reportData['informations_generales'] = [];

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_secondary_report_requires_geographic_localization_to_be_submitted(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['localisation'] = [];

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_secondary_draft_rejects_unknown_identification_fields(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['identification']['unexpected'] = 'Valeur non prévue';

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.identification');
    }

    public function test_private_secondary_draft_records_its_teaching_profile_per_teaching_type(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire', 'statut' => 'prive']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        unset($reportData['situation_financiere']);
        $reportData['informations_generales'] = [
            'types_enseignement' => [
                ['type' => 'laic', 'polyvalent' => true, 'conventionne' => false],
                ['type' => 'franco_arabe', 'polyvalent' => false, 'conventionne' => true],
            ],
        ];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.informations_generales.types_enseignement.1.conventionne', true);
    }

    public function test_primary_sortie_cannot_be_submitted_without_cep_results(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire', 'statut' => 'public']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completePrimaryReportData(AnnualReportType::Sortie);
        $reportData['resultats_examens']['examens'] = [];

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'report_type' => 'sortie',
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.resultats_examens.examens');
    }

    public function test_primary_report_cannot_be_submitted_when_establishment_status_is_unknown(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire', 'statut' => null]);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completePrimaryReportData();
        unset($reportData['situation_financiere']);

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('etablissement');
    }

    public function test_primary_draft_rejects_invalid_effective_course_start_date(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['deroulement_rentree'] = ['date_debut_effectif_cours' => '31/09/2026'];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.deroulement_rentree.date_debut_effectif_cours');
    }

    public function test_primary_draft_accepts_declared_management_bodies_and_members(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['organes_gestion'] = [
            'instances' => [[
                'nom' => 'Conseil de l’école',
                'existe' => true,
                'membres' => [[
                    'nom_complet' => 'Aminata Sawadogo',
                    'titre' => 'Présidente',
                    'statut' => 'Parent d’élève',
                    'contact' => '70000000',
                ]],
            ], [
                'nom' => 'Comité local',
                'existe' => false,
                'motif_absence' => 'En cours de mise en place',
            ]],
        ];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.organes_gestion.instances.0.membres.0.nom_complet', 'Aminata Sawadogo')
            ->assertJsonPath('data.data.organes_gestion.instances.1.existe', false);
    }

    public function test_secondary_draft_rejects_unknown_management_body_fields(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => [
                    'organes_gestion' => [
                        'instances' => [[
                            'nom' => 'Conseil de direction',
                            'existe' => true,
                            'champ_inconnu' => 'valeur non prévue',
                        ]],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.organes_gestion.instances.0');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_secondary_draft_keeps_management_instance_presence_separate_from_structure_members(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $reportData = $this->completeReportData();
        $reportData['organes_gestion']['instances'][0]['membres'] = [[
            'nom_complet' => 'Aminata Sawadogo',
            'titre' => 'Présidente',
            'statut' => 'Membre',
            'contact' => '70000000',
        ]];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.organes_gestion.instances.0');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_secondary_draft_accepts_documented_class_timetable_periods(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => [
                    'organisation_pedagogique' => [
                        'emplois_du_temps' => [[
                            'niveau' => '6e',
                            'classe' => '6e A',
                            'grille' => [
                                'lundi' => [
                                    '7h-8h' => 'Français',
                                    '15h-16h' => 'Mathématiques',
                                ],
                            ],
                        ]],
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.organisation_pedagogique.emplois_du_temps.0.grille.lundi.15h-16h', 'Mathématiques');
    }

    public function test_secondary_draft_rejects_primary_only_timetable_periods(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => [
                    'organisation_pedagogique' => [
                        'emplois_du_temps' => [[
                            'niveau' => '6e',
                            'classe' => '6e A',
                            'grille' => ['lundi' => ['14h-15h' => 'Français']],
                        ]],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.organisation_pedagogique.emplois_du_temps.0.grille.lundi');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_secondary_draft_accepts_teacher_identity_and_weekly_schedule(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => [
                    'fiches_professeurs' => [
                        'professeurs' => [[
                            'nom_complet' => 'Aminata Sawadogo',
                            'matricule' => 'ENS-001',
                            'contact' => '70000000',
                            'date_naissance' => '1985-04-12',
                            'lieu_naissance' => 'Ouagadougou',
                            'sexe' => 'femme',
                            'disciplines_enseignees' => ['Français'],
                            'titre_capacite' => 'CAPES',
                            'diplome_plus_eleve' => 'Master',
                            'date_prise_service_etablissement' => '2022-10-01',
                            'date_entree_fonction_publique' => '2015-10-01',
                            'reference_autorisation_enseigner' => 'AUT-123',
                            'statut' => 'fonctionnaire',
                            'second_etablissement' => null,
                            'emploi_du_temps' => [
                                'grille' => ['lundi' => ['7h-8h' => 'Français']],
                                'heures_dues' => 18,
                                'heures_assurees' => 16,
                            ],
                        ]],
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.fiches_professeurs.professeurs.0.emploi_du_temps.heures_assurees', 16);
    }

    public function test_secondary_draft_accepts_head_teachers_specific_subjects_and_evening_courses(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => [
                    'professeurs_principaux' => [
                        'professeurs' => [['classe' => '6e A', 'nom_complet' => 'Issa Kaboré']],
                    ],
                    'matieres_specifiques' => ['matieres' => ['Informatique', 'Musique']],
                    'cours_soir' => [
                        'existe' => true,
                        'annee_ouverture' => 2024,
                        'reference' => 'DEC-2024-001',
                        'organisateur' => 'association',
                        'denomination' => 'Cours du soir du lycée',
                        'directeur_nom_complet' => 'Mariam Traoré',
                        'directeur_contact' => '70112233',
                        'effectifs' => [[
                            'niveau' => '2nde',
                            'serie' => 'A',
                            'nombre_classes' => 2,
                            'filles' => 18,
                            'garcons' => 22,
                        ]],
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.professeurs_principaux.professeurs.0.classe', '6e A')
            ->assertJsonPath('data.data.cours_soir.effectifs.0.filles', 18);
    }

    public function test_secondary_draft_rejects_negative_evening_course_enrollment(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => [
                    'cours_soir' => [
                        'effectifs' => [[
                            'niveau' => '2nde',
                            'nombre_classes' => 1,
                            'filles' => -1,
                            'garcons' => 2,
                        ]],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.cours_soir.effectifs.0.filles');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_public_secondary_draft_accepts_state_assigned_admissions(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create([
            'type' => 'secondaire',
            'statut' => 'public',
        ]);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => [
                    'affectations_etat' => [
                        'public' => [
                            'admissions' => [[
                                'examen' => 'entree_6e',
                                'affectes_commission' => 42,
                                'recus_transfert' => 5,
                                'presents_15_novembre' => 44,
                            ]],
                        ],
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.affectations_etat.public.admissions.0.affectes_commission', 42);
    }

    public function test_private_secondary_draft_accepts_state_assignments_by_level_series_and_gender(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create([
            'type' => 'secondaire',
            'statut' => 'prive',
        ]);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => [
                    'affectations_etat' => [
                        'prive' => [
                            'post_primaire' => [[
                                'niveau' => '6e',
                                'anciens' => ['filles' => 2, 'garcons' => 3],
                                'nouveaux' => ['filles' => 12, 'garcons' => 15],
                            ]],
                            'secondaire' => [[
                                'niveau' => '2nde',
                                'serie' => 'A',
                                'anciens' => ['filles' => 1, 'garcons' => 2],
                                'nouveaux' => ['filles' => 10, 'garcons' => 13],
                            ]],
                        ],
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.affectations_etat.prive.secondaire.0.anciens.filles', 1);
    }

    public function test_public_secondary_draft_rejects_private_state_assignment_shape(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create([
            'type' => 'secondaire',
            'statut' => 'public',
        ]);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => [
                    'affectations_etat' => [
                        'prive' => ['post_primaire' => []],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.affectations_etat');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_primary_draft_rejects_status_inside_report_identification(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire', 'statut' => 'public']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['informations_generales'] = ['statut' => 'prive'];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.informations_generales');
    }

    public function test_primary_draft_accepts_edi_counts_by_grade(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['effectifs_edi'] = [
            'niveaux' => [[
                'niveau' => 'CP1',
                'filles' => 3,
                'garcons' => 2,
            ], [
                'niveau' => 'CM2',
                'filles' => 1,
                'garcons' => 4,
            ]],
        ];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.effectifs_edi.niveaux.1.garcons', 4);
    }

    public function test_primary_draft_rejects_edi_counts_above_total_enrollment(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['effectifs_edi'] = [
            'niveaux' => [[
                'niveau' => 'CP1',
                'filles' => 32,
                'garcons' => 0,
            ]],
        ];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.effectifs_edi.niveaux.0.filles');
    }

    public function test_primary_draft_rejects_secondary_only_sections(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['resultats_concours'] = [];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');
    }

    public function test_secondary_draft_rejects_primary_level_shape(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->completeReportData();
        $data['effectifs_eleves']['niveaux'] = [];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.effectifs_eleves');
    }

    public function test_primary_draft_accepts_class_timetable_on_shared_days_and_periods(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['organisation_pedagogique'] = [
            'emplois_du_temps' => [[
                'niveau' => 'CP1',
                'classe' => 'CP1 A',
                'enseignants_par_matiere' => [[
                    'matiere' => 'Lecture',
                    'enseignant' => 'Aminata Sawadogo',
                ]],
                'grille' => [
                    'lundi' => ['7h-8h' => 'Lecture'],
                    'samedi' => ['16h-17h30' => 'Calcul'],
                ],
                'heures_dues' => 24,
                'heures_assurees' => 22,
            ]],
        ];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.organisation_pedagogique.emplois_du_temps.0.enseignants_par_matiere.0.enseignant', 'Aminata Sawadogo')
            ->assertJsonPath('data.data.organisation_pedagogique.emplois_du_temps.0.grille.lundi.7h-8h', 'Lecture')
            ->assertJsonPath('data.data.organisation_pedagogique.emplois_du_temps.0.grille.samedi.16h-17h30', 'Calcul')
            ->assertJsonPath('data.data.organisation_pedagogique.emplois_du_temps.0.heures_assurees', 22);
    }

    public function test_primary_draft_rejects_duplicate_subjects_in_one_class_timetable(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['organisation_pedagogique'] = [
            'emplois_du_temps' => [[
                'niveau' => 'CP1',
                'classe' => 'CP1 A',
                'enseignants_par_matiere' => [
                    ['matiere' => 'Lecture', 'enseignant' => 'Awa Sawadogo'],
                    ['matiere' => ' lecture ', 'enseignant' => 'Moussa Traore'],
                ],
            ]],
        ];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.organisation_pedagogique.emplois_du_temps.0.enseignants_par_matiere.1.matiere');
    }

    public function test_primary_draft_rejects_non_text_difficulty_descriptions(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['difficultes_solutions']['domaines']['pedagogique']['difficultes'] = ['valeur invalide'];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.difficultes_solutions.domaines.pedagogique.difficultes');
    }

    public function test_primary_draft_validates_partnership_and_establishment_organization_data(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['partenariats'] = [[
            'type' => 'Association',
            'denomination' => 'Association locale',
            'domaines_action' => 'Appui scolaire',
            'date_mise_en_oeuvre' => 'Septembre 2026',
            'responsable' => 'Awa Sawadogo',
            'contact' => '70000000',
        ]];
        $data['organisation_etablissement'] = [
            'devise' => ['existe' => true, 'texte' => 'Réussir ensemble'],
            'charte' => true,
            'reglement_interieur_specifique' => true,
            'projet_etablissement' => false,
        ];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.partenariats.0.denomination', 'Association locale')
            ->assertJsonPath('data.data.organisation_etablissement.devise.existe', true);
    }

    public function test_primary_public_report_accepts_financial_data(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire', 'statut' => 'public']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['situation_financiere'] = [
            'exercice_precedent' => ['recettes' => ['autres_recettes' => 100000]],
            'exercice_en_cours' => ['depenses' => ['salaires_personnel' => 50000, 'autres_charges' => 2500]],
        ];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.situation_financiere.exercice_precedent.recettes.autres_recettes', 100000)
            ->assertJsonPath('data.data.situation_financiere.exercice_en_cours.depenses.autres_charges', 2500);
    }

    public function test_primary_private_report_rejects_financial_section(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire', 'statut' => 'prive']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->primaryReportData();
        $data['situation_financiere'] = [];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');
    }

    public function test_secondary_private_report_rejects_financial_section(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire', 'statut' => 'prive']);
        $agent->etablissements()->attach($etablissement);
        $data = $this->completeReportData();
        $data['situation_financiere'] = [];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $data,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');
    }

    public function test_primary_incomplete_report_cannot_be_submitted(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire', 'statut' => 'public']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completePrimaryReportData();
        $reportData['effectifs_eleves'] = [
            'niveaux' => [
                [
                    'niveau' => 'CP1',
                    'classes_pedagogiques' => 2,
                    'filles' => 31,
                    'garcons' => 28,
                    'salles_classe' => 2,
                ],
            ],
            'infrastructures' => ['batiments' => 3],
        ];
        $reportData['personnel_enseignant'] = [
            'effectif_total' => ['enseignantes' => 4, 'enseignants' => 3],
            'par_niveau' => [
                ['niveau' => 'CP1', 'enseignantes' => 1, 'enseignants' => 1],
            ],
        ];
        $reportData['personnel_direction'] = [
            'directeur' => [
                'nom_complet' => 'Awa Sawadogo',
                'sexe' => 'femme',
                'qualification' => 'CAP primaire',
                'assure_classe' => true,
            ],
        ];

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.situation_financiere.exercice_precedent.recettes.autres_recettes', 0)
            ->assertJsonPath('data.data.effectifs_eleves.infrastructures.batiments', 3)
            ->assertJsonPath('data.data.personnel_enseignant.effectif_total.enseignantes', 4)
            ->assertJsonPath('data.data.personnel_enseignant.par_niveau.0.enseignantes', 1)
            ->assertJsonPath('data.data.personnel_direction.directeur.nom_complet', 'Awa Sawadogo')
            ->assertJsonPath('data.data.personnel_direction.directeur.assure_classe', true)
            ->assertJsonPath('data.data.personnel_administration.personnels.0.fonction', 'Secrétaire')
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.effectifs_eleves.niveaux');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_primary_draft_rejects_negative_level_staff_and_infrastructure_counts(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->primaryReportData();
        $reportData['effectifs_eleves'] = [
            'niveaux' => [[
                'niveau' => 'CP1',
                'classes_pedagogiques' => 1,
                'filles' => 10,
                'garcons' => 12,
                'salles_classe' => 1,
            ]],
            'infrastructures' => ['batiments' => 1],
        ];
        $reportData['personnel_enseignant'] = [
            'effectif_total' => ['enseignantes' => 4, 'enseignants' => 3],
            'par_niveau' => [[
                'niveau' => 'CP1',
                'enseignantes' => -1,
                'enseignants' => 1,
            ]],
        ];
        $reportData['personnels_appui_soutien']['fonctions'][0]['femmes'] = -1;

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'data.personnel_enseignant.par_niveau.0.enseignantes',
                'data.personnels_appui_soutien.fonctions.0.femmes',
            ]);

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_primary_draft_rejects_duplicate_level_rows(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->primaryReportData();
        $reportData['effectifs_eleves']['niveaux'][] = $reportData['effectifs_eleves']['niveaux'][0];
        $reportData['personnel_enseignant']['par_niveau'][] = $reportData['personnel_enseignant']['par_niveau'][0];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'data.effectifs_eleves.niveaux.1.niveau',
                'data.personnel_enseignant.par_niveau.1.niveau',
            ]);

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_primary_sortie_draft_rejects_negative_cep_results(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'primaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->primaryReportData();
        $reportData['resultats_examens'] = [
            'examens' => [[
                'examen' => 'CEP',
                'presentes' => ['filles' => 20, 'garcons' => 18],
                'admis' => ['filles' => -1, 'garcons' => 16],
            ]],
        ];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'report_type' => 'sortie',
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.resultats_examens.examens.0.admis.filles');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_sortie_report_cannot_be_submitted_when_admitted_count_exceeds_candidates(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData(AnnualReportType::Sortie);
        $reportData['resultats_examens']['examens'][0]['admis']['filles'] = 46;

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'report_type' => 'sortie',
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_rentree_report_cannot_be_submitted_when_contest_admissions_exceed_attendance(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['resultats_concours']['concours'][0]['admis']['filles'] = 5;
        $reportData['resultats_concours']['concours'][0]['presents']['filles'] = 4;

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_agent_cannot_save_negative_teaching_staff_counts(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['personnel_enseignant']['public'][0]['permanents']['femmes'] = -1;

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.personnel_enseignant.public.0.permanents.femmes');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_agent_cannot_save_management_staff_with_an_unsupported_sex_value(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['personnel_direction']['public'][0]['sexe'] = 'X';

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.personnel_direction.public.0.sexe');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_agent_cannot_save_negative_administration_staff_counts(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['personnel_administration']['public'][0]['snd']['hommes'] = -1;

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.personnel_administration.public.0.snd.hommes');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_agent_cannot_save_negative_specific_staff_counts(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['personnels_specifiques']['public']['bibliothecaires']['femmes'] = -1;

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.personnels_specifiques.public.bibliothecaires.femmes');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_agent_cannot_save_negative_support_staff_counts(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['personnels_appui_soutien']['public']['agent_public']['gardien_vigile']['femmes'] = -1;

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                'data.personnels_appui_soutien.public.agent_public.gardien_vigile.femmes',
            );

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_submission_requires_a_reason_when_a_start_of_year_activity_was_not_realized(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['preparation_rentree']['activites']['elaboration_budget']['realisee'] = false;
        $reportData['preparation_rentree']['activites']['elaboration_budget']['observations'] = null;

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_submission_requires_the_motto_text_when_the_establishment_has_a_motto(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['organisation_etablissement']['devise']['texte'] = null;

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_submission_rejects_a_partnership_without_its_contact_information(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['partenariats'] = [[
            'type' => 'Partenaire local',
            'denomination' => 'Association scolaire',
            'domaines_action' => 'Appui pédagogique',
            'date_mise_en_oeuvre' => 'Septembre 2026',
            'responsable' => 'Mariam Sawadogo',
        ]];

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_agent_cannot_save_numeric_text_in_a_difficulty_description(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['difficultes_solutions']['domaines']['pedagogique']['difficultes'] = ['Erreur'];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.difficultes_solutions.domaines.pedagogique.difficultes');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_agent_cannot_save_negative_vocational_student_counts(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['eleves_metiers']['metiers'] = [[
            'metier' => 'Mécanique',
            'filles' => 2,
            'garcons' => -1,
        ]];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.eleves_metiers.metiers.0.garcons');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_agent_cannot_save_negative_edi_counts(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['effectifs_edi']['post_primaire'] = [[
            'niveau' => '3e',
            'filles' => -1,
            'garcons' => 2,
        ]];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.effectifs_edi.post_primaire.0.filles');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_secondary_draft_rejects_post_primary_edi_above_same_grade_enrollment(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['effectifs_edi']['post_primaire'][0]['filles'] = 53;

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.effectifs_edi.post_primaire.0.filles');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_secondary_draft_rejects_edi_above_enrollment_in_the_same_series(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['effectifs_eleves']['secondaire'][] = [
            'niveau' => '2nde',
            'serie' => 'C',
            'nombre_classes' => 1,
            'filles' => 100,
            'garcons' => 100,
        ];
        $reportData['effectifs_edi']['secondaire'] = [[
            'niveau' => '2nde',
            'serie' => 'A',
            'filles' => 46,
            'garcons' => 0,
        ]];

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.effectifs_edi.secondaire.0.filles');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_secondary_draft_update_rejects_edi_above_enrollment(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $reportData['effectifs_edi']['secondaire'][0]['filles'] = 46;

        $this->putJson('/api/annual-reports/'.$reportId, ['data' => $reportData])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.effectifs_edi.secondaire.0.filles');

        $this->assertSame(
            0,
            AnnualReport::query()->findOrFail($reportId)->data['effectifs_edi']['secondaire'][0]['filles'],
        );
    }

    public function test_submission_rejects_duplicate_teaching_discipline_rows_in_one_category(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $duplicateRow = $reportData['personnel_enseignant']['public'][0];
        $duplicateRow['discipline'] = mb_strtolower($duplicateRow['discipline']);
        $reportData['personnel_enseignant']['public'][] = $duplicateRow;

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_agent_cannot_save_negative_student_enrollment_counts(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['effectifs_eleves']['secondaire'][0]['filles'] = -1;

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data.effectifs_eleves.secondaire.0.filles');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    public function test_submission_rejects_duplicate_level_series_enrollment_rows(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);
        $reportData = $this->completeReportData();
        $reportData['effectifs_eleves']['secondaire'][] = $reportData['effectifs_eleves']['secondaire'][0];

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $reportData,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
    }

    public function test_agent_cannot_create_or_view_reports_for_an_unassigned_establishment(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $otherAgent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $unassigned = Etablissement::factory()->create(['type' => 'secondaire']);
        $otherAgent->etablissements()->attach($unassigned);

        $otherReport = $this->actingAs($otherAgent)
            ->postJson('/api/etablissements/'.$unassigned->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $this->completeReportData(),
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$unassigned->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $this->completeReportData(),
            ])
            ->assertNotFound();

        $this->getJson('/api/annual-reports/'.$otherReport)->assertNotFound();
        $this->getJson('/api/annual-reports')->assertJsonCount(0, 'data');
    }

    public function test_report_requires_all_sections_before_submission(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => ['identification' => []],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->submitReport((int) $reportId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data')
            ->assertJsonPath(
                'errors.data.0',
                'Sections manquantes : '.implode(', ', AnnualReportSections::missing(
                    ['identification' => []],
                    AnnualReportType::Rentree,
                    EtablissementType::Secondaire,
                    'public',
                )).'.',
            );

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'draft',
        ]);
        $this->assertDatabaseCount('annual_report_events', 1);
    }

    public function test_secondary_draft_accepts_compositions_for_statutory_and_other_structures(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $this->completeReportData(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.data.organes_gestion.structures.0.categorie', 'statutaire')
            ->assertJsonPath('data.data.organes_gestion.structures.1.nom', 'Bureau animation sportive');
    }

    public function test_report_moves_through_dse_and_dgss_reviews_and_becomes_read_only(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $dse = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $dgss = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDgss,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $reportId = $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => $this->completeReportData(),
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($agent);

        $this->submitReport((int) $reportId)
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_dse');

        $this->postJson('/api/annual-reports/'.$reportId.'/dse-review', [
            'decision' => 'return',
            'comment' => 'Veuillez compléter les informations.',
        ])->assertForbidden();

        $this->actingAs($dse)
            ->postJson('/api/annual-reports/'.$reportId.'/dse-review', [
                'decision' => 'approve',
            ])
            ->assertUnprocessable();

        $this->actingAs($dse)
            ->postJson('/api/annual-reports/'.$reportId.'/dse-review', [
                'decision' => 'return',
                'comment' => 'Veuillez compléter les informations.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'returned_to_agent');

        $this->actingAs($agent)
            ->putJson('/api/annual-reports/'.$reportId, [
                'data' => $this->completeReportData(),
            ])
            ->assertOk();

        $this->submitReport((int) $reportId)
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_dse');

        $this->actingAs($dse)
            ->postJson('/api/annual-reports/'.$reportId.'/dse-review', [
                'decision' => 'forward',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_dgss');

        $this->actingAs($dgss)
            ->postJson('/api/annual-reports/'.$reportId.'/dgss-review', [
                'decision' => 'return',
            ])
            ->assertUnprocessable();

        $this->actingAs($dgss)
            ->postJson('/api/annual-reports/'.$reportId.'/dgss-review', [
                'decision' => 'return',
                'comment' => 'Correction demandée avant validation finale.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'returned_to_dse');

        $this->actingAs($dse)
            ->postJson('/api/annual-reports/'.$reportId.'/dse-review', [
                'decision' => 'forward',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_dgss');

        $this->actingAs($dgss)
            ->postJson('/api/annual-reports/'.$reportId.'/dgss-review', [
                'decision' => 'approve',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->actingAs($agent)
            ->putJson('/api/annual-reports/'.$reportId, [
                'data' => $this->completeReportData(),
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportId,
            'status' => 'approved',
        ]);
        $this->assertDatabaseHas('annual_report_events', [
            'annual_report_id' => $reportId,
            'actor_id' => $dgss->id,
            'action' => 'approved_by_dgss',
            'to_status' => 'approved',
        ]);
        $this->assertDatabaseCount('annual_report_events', 9);
    }

    public function test_dse_dgss_and_superadmin_cannot_review_outside_their_assigned_stage(): void
    {
        $dse = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $dgss = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDgss,
        ]);
        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);

        $reportAtDse = AnnualReport::query()->create([
            'etablissement_id' => $etablissement->id,
            'created_by' => $dse->id,
            'school_year' => '2026-2027',
            'report_type' => AnnualReportType::Rentree,
            'form_version' => 1,
            'status' => AnnualReportStatus::SubmittedToDse,
            'data' => [],
        ]);
        $reportAtDgss = AnnualReport::query()->create([
            'etablissement_id' => Etablissement::factory()->create(['type' => 'secondaire'])->id,
            'created_by' => $dse->id,
            'school_year' => '2026-2027',
            'report_type' => AnnualReportType::Rentree,
            'form_version' => 1,
            'status' => AnnualReportStatus::SubmittedToDgss,
            'data' => [],
        ]);

        $this->actingAs($dse)
            ->postJson('/api/annual-reports/'.$reportAtDse->id.'/dgss-review', [
                'decision' => 'return',
                'comment' => 'Retour de test.',
            ])
            ->assertForbidden();

        $this->actingAs($dgss)
            ->postJson('/api/annual-reports/'.$reportAtDse->id.'/dse-review', [
                'decision' => 'forward',
            ])
            ->assertForbidden();

        $this->actingAs($superadmin)
            ->postJson('/api/annual-reports/'.$reportAtDgss->id.'/dgss-review', [
                'decision' => 'approve',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportAtDse->id,
            'status' => AnnualReportStatus::SubmittedToDse->value,
        ]);
        $this->assertDatabaseHas('annual_reports', [
            'id' => $reportAtDgss->id,
            'status' => AnnualReportStatus::SubmittedToDgss->value,
        ]);
    }

    public function test_report_payload_rejects_unknown_top_level_sections(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create(['type' => 'secondaire']);
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->postJson('/api/etablissements/'.$etablissement->id.'/annual-reports', [
                'school_year' => '2026-2027',
                'data' => ['unexpected_section' => []],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');

        $this->assertDatabaseCount('annual_reports', 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function submitReport(int $reportId): TestResponse
    {
        $report = AnnualReport::query()->findOrFail($reportId);
        $deadlineAttributes = [
            'school_year' => $report->school_year,
            'report_type' => $report->report_type->value,
            'agent_function_scope' => 'all_agents',
        ];

        if (! AnnualReportDeadline::query()->where($deadlineAttributes)->exists()) {
            AnnualReportDeadline::factory()->create([
                ...$deadlineAttributes,
                'due_at' => now()->addYears(5),
                'created_by' => $report->created_by,
                'updated_by' => $report->created_by,
            ]);
        }

        return $this->postJson('/api/annual-reports/'.$reportId.'/submit');
    }

    /**
     * @return array<string, mixed>
     */
    private function completeReportData(AnnualReportType $reportType = AnnualReportType::Rentree): array
    {
        $data = array_fill_keys(AnnualReportSections::keysForType($reportType), []);
        $data['identification'] = ['administrative_code' => 'ETB-001'];
        $data['localisation'] = [
            'region' => 'Centre',
            'province' => 'Kadiogo',
            'commune' => 'Ouagadougou',
            'arrondissement' => '1',
            'secteur' => '1',
        ];
        $data['informations_generales'] = [
            'types_enseignement' => [[
                'type' => 'laic',
                'polyvalent' => false,
            ]],
        ];
        $data['effectifs_eleves'] = [
            'post_primaire' => [
                [
                    'niveau' => '3e',
                    'nombre_classes' => 4,
                    'filles' => 52,
                    'garcons' => 48,
                ],
            ],
            'secondaire' => [
                [
                    'niveau' => '2nde',
                    'serie' => 'A',
                    'nombre_classes' => 2,
                    'filles' => 45,
                    'garcons' => 38,
                ],
            ],
            'infrastructures' => [
                'salles_abri_precaire' => 0,
                'salles_emprunt' => 1,
                'salles_non_utilisees' => 0,
            ],
        ];
        $data['effectifs_edi'] = [
            'post_primaire' => [
                ['niveau' => '3e', 'filles' => 1, 'garcons' => 2],
            ],
            'secondaire' => [
                ['niveau' => '2nde', 'serie' => 'A', 'filles' => 0, 'garcons' => 0],
            ],
        ];
        $data['organisation_pedagogique'] = ['emplois_du_temps' => []];
        foreach ([
            ['niveau' => '3e', 'serie' => null, 'nombre_classes' => 4],
            ['niveau' => '2nde', 'serie' => 'A', 'nombre_classes' => 2],
        ] as $level) {
            for ($classNumber = 1; $classNumber <= $level['nombre_classes']; $classNumber++) {
                $timetable = [
                    'niveau' => $level['niveau'],
                    'classe' => $level['niveau'].' '.$classNumber,
                    'grille' => ['lundi' => ['7h-8h' => 'Cours']],
                ];

                if ($level['serie'] !== null) {
                    $timetable['serie'] = $level['serie'];
                }

                $data['organisation_pedagogique']['emplois_du_temps'][] = $timetable;
            }
        }
        $data['organes_gestion'] = [
            'instances' => [
                ['nom' => 'Conseil de gestion', 'existe' => true],
                ['nom' => 'Conseil de direction', 'existe' => false, 'motif_absence' => 'Instance non constituee'],
                ['nom' => "Conseil d'etablissement", 'existe' => false, 'motif_absence' => 'Instance non constituee'],
                ['nom' => 'Conseil des prof.', 'existe' => false, 'motif_absence' => 'Instance non constituee'],
                ['nom' => 'Conseil de discipline', 'existe' => false, 'motif_absence' => 'Instance non constituee'],
                ['nom' => "Conseils d'enseignement", 'existe' => false, 'motif_absence' => 'Instance non constituee'],
                ['nom' => 'Conseils de classe', 'existe' => false, 'motif_absence' => 'Instance non constituee'],
                ['nom' => 'Commission RCE', 'existe' => false, 'motif_absence' => 'Instance non constituee'],
            ],
            'structures' => [
                [
                    'categorie' => 'statutaire',
                    'nom' => 'Conseil de gestion',
                    'membres' => [[
                        'nom_complet' => 'Aminata Sawadogo',
                        'titre' => 'Presidente',
                        'statut' => 'Membre',
                        'contact' => '70000000',
                    ]],
                ],
                [
                    'categorie' => 'autre',
                    'nom' => 'Bureau animation sportive',
                    'membres' => [[
                        'nom_complet' => 'Moussa Traore',
                        'titre' => 'President',
                        'statut' => 'Membre',
                        'contact' => '71000000',
                    ]],
                ],
            ],
        ];
        $data['resultats_concours'] = [
            'concours' => array_map(
                fn (string $contest): array => [
                    'concours' => $contest,
                    'inscrits' => ['filles' => 0, 'garcons' => 0],
                    'presents' => ['filles' => 0, 'garcons' => 0],
                    'admis' => ['filles' => 0, 'garcons' => 0],
                ],
                ['entree_2nde', 'entree_1ere_bep', 'entree_1ere_bac_pro'],
            ),
        ];
        $data['personnel_enseignant'] = [
            'public' => [
                [
                    'discipline' => 'Français',
                    'permanents' => ['femmes' => 3, 'hommes' => 5],
                    'non_permanents' => ['femmes' => 1, 'hommes' => 0],
                    'vacataires' => ['femmes' => 0, 'hommes' => 0],
                    'postes_a_pourvoir' => 0,
                ],
            ],
            'prive' => [],
        ];
        $data['personnel_direction'] = [
            'public' => [
                [
                    'fonction' => 'Proviseur',
                    'nom_complet' => 'Aminata Ouédraogo',
                    'sexe' => 'femme',
                    'titre_capacite' => 'CAPES',
                    'disciplines_enseignees' => ['Français'],
                    'observations' => null,
                ],
            ],
            'prive' => [],
        ];
        $data['personnel_administration'] = [
            'public' => [
                [
                    'fonction' => 'Conseiller d’éducation',
                    'fonctionnaire' => ['femmes' => 1, 'hommes' => 1],
                    'snd' => ['femmes' => 0, 'hommes' => 0],
                    'cooperant' => ['femmes' => 0, 'hommes' => 0],
                    'benevole' => ['femmes' => 0, 'hommes' => 0],
                    'contractuel_etablissement' => ['femmes' => 0, 'hommes' => 0],
                    'autres' => ['femmes' => 0, 'hommes' => 0],
                    'postes_a_pourvoir' => 0,
                ],
            ],
            'prive' => [
                [
                    'fonction' => 'Secrétaire',
                    'permanent' => ['femmes' => 1, 'hommes' => 0],
                    'cooperant' => ['femmes' => 0, 'hommes' => 0],
                    'benevole' => ['femmes' => 0, 'hommes' => 0],
                    'contractuel_etablissement' => ['femmes' => 0, 'hommes' => 0],
                    'autres' => ['femmes' => 0, 'hommes' => 0],
                    'postes_a_pourvoir' => 0,
                ],
            ],
        ];
        $specificStaffCategories = [
            'bibliothecaires',
            'techniciens_superieurs_labo_atelier',
            'laborantins',
            'agents_action_sociale',
            'personnel_medico_scolaire',
        ];
        $data['personnels_specifiques'] = [
            'public' => array_fill_keys($specificStaffCategories, ['femmes' => 0, 'hommes' => 0]),
            'prive' => array_fill_keys($specificStaffCategories, ['femmes' => 0, 'hommes' => 0]),
        ];
        $supportStaffJobs = [
            'gardien_vigile',
            'agent_liaison',
            'cantiniere',
            'chauffeur',
            'reprographe',
            'manoeuvre',
        ];
        $supportEmploymentRows = array_fill_keys(
            ['agent_public', 'agent_communal', 'contractuel_volontaire'],
            array_fill_keys($supportStaffJobs, ['femmes' => 0, 'hommes' => 0]) + ['autres' => []],
        );
        $data['personnels_appui_soutien'] = [
            'public' => $supportEmploymentRows,
            'prive' => $supportEmploymentRows,
        ];
        $preparationActivityKeys = [
            'elaboration_budget',
            'rencontre_conseil_ecole',
            'rencontre_autorites',
            'preparation_emplois_temps',
            'affectation_eleves_concours',
            'affectation_personnels_convenances',
        ];
        $data['preparation_rentree'] = [
            'activites' => array_fill_keys($preparationActivityKeys, [
                'realisee' => true,
                'date_periode' => 'Septembre 2026',
                'observations' => null,
            ]),
            'autres' => [],
        ];
        $startOfYearActivityKeys = [
            'conseil_direction',
            'entretien_reparations',
            'nettoyage_domaine_scolaire',
            'conseil_gestion',
            'commission_recrutement',
            'remise_emplois_temps',
            'preparation_cahiers_registres',
            'conseil_etablissement',
            'conseil_professeurs',
            'conseil_discipline',
            'conseils_enseignement',
            'accueil_installation_eleves',
        ];
        $data['deroulement_rentree'] = [
            'activites' => array_fill_keys($startOfYearActivityKeys, [
                'realisee' => true,
                'date_periode' => 'Octobre 2026',
                'observations' => null,
            ]),
            'autres' => [],
        ];
        $data['organisation_etablissement'] = [
            'devise' => ['existe' => true, 'texte' => 'Travail et discipline'],
            'charte' => true,
            'reglement_interieur_specifique' => true,
            'projet_etablissement' => false,
        ];
        $difficultyDomains = [
            'pedagogique',
            'ressources_humaines',
            'financier',
            'matieres_oeuvre',
            'infrastructures_equipements',
        ];
        $data['difficultes_solutions'] = [
            'domaines' => array_fill_keys($difficultyDomains, [
                'difficultes' => null,
                'solutions_envisagees' => null,
            ]),
            'autres' => [],
        ];
        $data['eleves_metiers'] = ['metiers' => []];
        $data['situation_financiere'] = [
            'exercice_precedent' => ['recettes' => [], 'depenses' => []],
            'exercice_en_cours' => ['recettes' => [], 'depenses' => []],
        ];

        foreach (['exercice_precedent', 'exercice_en_cours'] as $year) {
            foreach ([
                'recettes' => ['frais_participation_scolarite', 'autres_contributions_ce', 'subvention_vacation', 'subventions_collectivites_territoriales', 'autres_recettes'],
                'depenses' => ['reversement_10_pourcent_dr_dp', 'salaires_personnel', 'frais_vacation', 'investissements_equipements'],
            ] as $category => $rows) {
                foreach ($rows as $row) {
                    $data['situation_financiere'][$year][$category][$row] = 0;
                }
            }
        }

        if ($reportType === AnnualReportType::Sortie) {
            $data['resultats_examens'] = [
                'examens' => [
                    [
                        'examen' => 'Examen de fin d’année',
                        'presentes' => ['filles' => 45, 'garcons' => 38],
                        'admis' => ['filles' => 40, 'garcons' => 34],
                    ],
                ],
            ];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function primaryReportData(): array
    {
        $data = $this->completeReportData();
        $data['organisation_pedagogique'] = ['emplois_du_temps' => []];
        unset($data['organes_gestion']['structures']);
        $data['informations_generales'] = [
            'polyvalent' => false,
            'conventionne' => false,
            'types_enseignement' => ['laic'],
        ];
        $data['effectifs_eleves'] = [
            'niveaux' => [[
                'niveau' => 'CP1',
                'classes_pedagogiques' => 2,
                'filles' => 31,
                'garcons' => 28,
                'salles_classe' => 2,
            ]],
            'infrastructures' => ['batiments' => 3],
        ];
        $data['effectifs_edi'] = ['niveaux' => []];
        $data['personnel_enseignant'] = [
            'effectif_total' => ['enseignantes' => 4, 'enseignants' => 3],
            'par_niveau' => [[
                'niveau' => 'CP1',
                'enseignantes' => 1,
                'enseignants' => 1,
            ]],
        ];
        $data['personnel_direction'] = [
            'directeur' => [
                'nom_complet' => 'Awa Sawadogo',
                'sexe' => 'femme',
                'qualification' => 'CAP primaire',
                'assure_classe' => true,
            ],
        ];
        $data['personnel_administration'] = [
            'personnels' => [[
                'fonction' => 'Secrétaire',
                'femmes' => 1,
                'hommes' => 0,
            ]],
        ];
        $data['personnels_appui_soutien'] = [
            'fonctions' => [[
                'fonction' => 'gardien_vigile',
                'femmes' => 0,
                'hommes' => 1,
            ]],
            'autres' => [[
                'designation' => 'Aide communautaire',
                'femmes' => 1,
                'hommes' => 0,
            ]],
        ];

        return array_intersect_key(
            $data,
            array_flip(AnnualReportSections::keysForType(AnnualReportType::Rentree, EtablissementType::Primaire)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function completePrimaryReportData(AnnualReportType $reportType = AnnualReportType::Rentree): array
    {
        $data = $this->primaryReportData();
        $levels = ['CP1', 'CP2', 'CE1', 'CE2', 'CM1', 'CM2'];
        $data['effectifs_eleves']['niveaux'] = [];
        $data['effectifs_edi']['niveaux'] = [];
        $data['personnel_enseignant'] = [
            'effectif_total' => ['enseignantes' => 3, 'enseignants' => 3],
            'par_niveau' => [],
        ];
        $data['organisation_pedagogique'] = ['emplois_du_temps' => []];

        foreach ($levels as $level) {
            $data['effectifs_eleves']['niveaux'][] = [
                'niveau' => $level,
                'classes_pedagogiques' => 1,
                'filles' => 0,
                'garcons' => 0,
                'salles_classe' => 1,
            ];
            $data['effectifs_edi']['niveaux'][] = [
                'niveau' => $level,
                'filles' => 0,
                'garcons' => 0,
            ];
            $data['personnel_enseignant']['par_niveau'][] = [
                'niveau' => $level,
                'enseignantes' => 1,
                'enseignants' => 1,
            ];
            $data['organisation_pedagogique']['emplois_du_temps'][] = [
                'niveau' => $level,
                'classe' => $level.' A',
                'grille' => ['lundi' => ['7h-8h' => 'Cours']],
                'heures_dues' => 24,
                'heures_assurees' => 24,
                'enseignants_par_matiere' => [[
                    'matiere' => 'Cours général',
                    'enseignant' => 'Enseignant '.$level,
                ]],
            ];
        }

        $data['effectifs_eleves']['infrastructures']['batiments'] = 1;
        $data['deroulement_rentree']['date_debut_effectif_cours'] = '2026-10-01';
        $data['personnel_direction']['directeur'] = [
            'nom_complet' => 'Awa Sawadogo',
            'sexe' => 'femme',
            'qualification' => 'CAP primaire',
            'assure_classe' => true,
        ];
        $data['organes_gestion'] = [
            'instances' => [
                [
                    'nom' => "Conseil de l'ecole",
                    'existe' => true,
                    'membres' => [[
                        'nom_complet' => 'Aminata Sawadogo',
                        'titre' => 'Presidente',
                        'statut' => 'Membre',
                        'contact' => '70000000',
                    ]],
                ],
                ['nom' => 'Comite local', 'existe' => false, 'motif_absence' => 'En cours de mise en place'],
            ],
        ];
        $data['situation_financiere'] = [
            'exercice_precedent' => ['recettes' => [], 'depenses' => []],
            'exercice_en_cours' => ['recettes' => [], 'depenses' => []],
        ];

        foreach (['exercice_precedent', 'exercice_en_cours'] as $year) {
            foreach ([
                'recettes' => ['frais_participation_scolarite', 'autres_contributions_ce', 'subvention_vacation', 'subventions_collectivites_territoriales', 'autres_recettes'],
                'depenses' => ['reversement_10_pourcent_dr_dp', 'salaires_personnel', 'frais_vacation', 'investissements_equipements'],
            ] as $category => $rows) {
                foreach ($rows as $row) {
                    $data['situation_financiere'][$year][$category][$row] = 0;
                }
            }
        }

        if ($reportType === AnnualReportType::Sortie) {
            $data['resultats_examens'] = [
                'examens' => [[
                    'examen' => 'CEP',
                    'presentes' => ['filles' => 0, 'garcons' => 0],
                    'admis' => ['filles' => 0, 'garcons' => 0],
                ]],
            ];
        }

        return $data;
    }
}
