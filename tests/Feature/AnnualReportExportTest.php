<?php

namespace Tests\Feature;

use App\Actions\AnnualReports\BuildAnnualReportExportDataAction;
use App\AnnualReportStatus;
use App\AnnualReportType;
use App\EtablissementType;
use App\Models\AnnualReport;
use App\Models\Etablissement;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;
use ZipArchive;

class AnnualReportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_admin_can_download_an_approved_report_as_pdf(): void
    {
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $report = $this->createReport($admin, AnnualReportStatus::Approved);

        $response = $this->actingAs($admin)
            ->get(route('annual-reports.export.pdf', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('rapport-rentree-2026-2027-ETB-001.pdf');

        $this->assertSame('%PDF-', substr($response->streamedContent(), 0, 5));
    }

    public function test_authorized_admin_can_download_an_approved_report_as_word_document(): void
    {
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $report = $this->createReport($admin, AnnualReportStatus::Approved);

        $response = $this->actingAs($admin)
            ->get(route('annual-reports.export.word', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->assertDownload('rapport-rentree-2026-2027-ETB-001.docx');

        $binaryResponse = $response->baseResponse;
        if (! $binaryResponse instanceof BinaryFileResponse) {
            self::fail('Expected a binary Word document response.');
        }

        $archive = new ZipArchive;
        $this->assertSame(true, $archive->open($binaryResponse->getFile()->getPathname()));
        $document = $archive->getFromName('word/document.xml');
        $archive->close();

        $this->assertIsString($document);
        $this->assertStringContainsString('OUV-REF-4242', $document);
        $this->assertStringContainsString('6e', $document);
        $this->assertStringContainsString('46', $document);
        $this->assertStringContainsString('10', $document);
        $this->assertStringContainsString('9', $document);
        $storedReport = AnnualReport::query()->findOrFail($report->id);
        $this->assertArrayNotHasKey('totaux', $storedReport->data['effectifs_eleves']);
        $this->assertArrayNotHasKey('totaux', $storedReport->data['personnel_enseignant']);
        $this->assertArrayNotHasKey('totaux_calcules', $storedReport->data['personnel_enseignant']['public'][0]);
    }

    public function test_authorized_admin_can_download_an_approved_report_as_excel_workbook(): void
    {
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $report = $this->createReport($admin, AnnualReportStatus::Approved);

        $response = $this->actingAs($admin)
            ->get(route('annual-reports.export.excel', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertDownload('rapport-rentree-2026-2027-ETB-001.xlsx');

        $binaryResponse = $response->baseResponse;
        if (! $binaryResponse instanceof BinaryFileResponse) {
            self::fail('Expected a binary Excel workbook response.');
        }

        $reader = new XlsxReader;
        $reader->open($binaryResponse->getFile()->getPathname());
        $values = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                foreach ($row->toArray() as $value) {
                    if (is_scalar($value)) {
                        $values[] = (string) $value;
                    }
                }
            }
        }

        $reader->close();

        $this->assertContains('OUV-REF-4242', $values);
        $this->assertContains('6e', $values);
        $this->assertContains('46', $values);
        $this->assertContains('10', $values);
        $this->assertContains('9', $values);
    }

    public function test_export_data_calculates_primary_and_secondary_enrollment_totals(): void
    {
        $action = new BuildAnnualReportExportDataAction;
        $supportJobNames = [
            'gardien_vigile',
            'agent_liaison',
            'cantiniere',
            'chauffeur',
            'reprographe',
            'manoeuvre',
        ];
        $emptySupportJobs = array_fill_keys($supportJobNames, ['femmes' => 0, 'hommes' => 0]);
        $publicSupportRows = array_fill_keys(
            ['agent_public', 'agent_communal', 'contractuel_volontaire'],
            [...$emptySupportJobs, 'autres' => []],
        );
        $publicSupportRows['agent_public']['gardien_vigile'] = ['femmes' => 1, 'hommes' => 2];
        $publicSupportRows['agent_public']['agent_liaison'] = ['femmes' => 0, 'hommes' => 1];
        $publicSupportRows['agent_public']['autres'] = [[
            'designation' => 'Agent de sécurité',
            'femmes' => 1,
            'hommes' => 0,
        ]];
        $privateSupportRows = array_fill_keys(
            ['agent_public', 'agent_communal', 'contractuel_volontaire'],
            [...$emptySupportJobs, 'autres' => []],
        );
        $secondaryData = [
            'effectifs_eleves' => [
                'post_primaire' => [
                    ['niveau' => '6e', 'nombre_classes' => 2, 'filles' => 12, 'garcons' => 16],
                ],
                'secondaire' => [
                    ['niveau' => '2nde', 'serie' => 'A', 'nombre_classes' => 1, 'filles' => 8, 'garcons' => 10],
                ],
            ],
            'effectifs_edi' => [
                'post_primaire' => [
                    ['niveau' => '6e', 'filles' => 3, 'garcons' => 4],
                ],
                'secondaire' => [
                    ['niveau' => '2nde', 'serie' => 'A', 'filles' => 2, 'garcons' => 1],
                ],
            ],
            'personnel_enseignant' => [
                'public' => [[
                    'discipline' => 'Français',
                    'permanents' => ['femmes' => 3, 'hommes' => 5],
                    'non_permanents' => ['femmes' => 1, 'hommes' => 0],
                    'vacataires' => ['femmes' => 0, 'hommes' => 0],
                    'postes_a_pourvoir' => 2,
                ]],
                'prive' => [],
            ],
            'personnel_administration' => [
                'public' => [[
                    'fonction' => 'Conseiller d’éducation',
                    'fonctionnaire' => ['femmes' => 2, 'hommes' => 3],
                    'snd' => ['femmes' => 1, 'hommes' => 0],
                    'cooperant' => ['femmes' => 0, 'hommes' => 1],
                    'benevole' => ['femmes' => 0, 'hommes' => 0],
                    'contractuel_etablissement' => ['femmes' => 0, 'hommes' => 1],
                    'autres' => ['femmes' => 0, 'hommes' => 0],
                    'postes_a_pourvoir' => 4,
                ]],
                'prive' => [],
            ],
            'personnels_specifiques' => [
                'public' => [
                    'bibliothecaires' => ['femmes' => 1, 'hommes' => 0],
                    'techniciens_superieurs_labo_atelier' => ['femmes' => 2, 'hommes' => 1],
                    'laborantins' => ['femmes' => 0, 'hommes' => 3],
                    'agents_action_sociale' => ['femmes' => 1, 'hommes' => 1],
                    'personnel_medico_scolaire' => ['femmes' => 2, 'hommes' => 2],
                ],
                'prive' => [
                    'bibliothecaires' => ['femmes' => 0, 'hommes' => 0],
                    'techniciens_superieurs_labo_atelier' => ['femmes' => 0, 'hommes' => 0],
                    'laborantins' => ['femmes' => 0, 'hommes' => 0],
                    'agents_action_sociale' => ['femmes' => 0, 'hommes' => 0],
                    'personnel_medico_scolaire' => ['femmes' => 0, 'hommes' => 0],
                ],
            ],
            'personnels_appui_soutien' => [
                'public' => $publicSupportRows,
                'prive' => $privateSupportRows,
            ],
        ];

        $secondaryExportData = $action->handle($secondaryData, EtablissementType::Secondaire);

        $this->assertSame([
            'post_primaire' => ['classes' => 2, 'filles' => 12, 'garcons' => 16, 'eleves' => 28],
            'secondaire' => ['classes' => 1, 'filles' => 8, 'garcons' => 10, 'eleves' => 18],
            'total' => ['classes' => 3, 'filles' => 20, 'garcons' => 26, 'eleves' => 46],
        ], $secondaryExportData['effectifs_eleves']['totaux']);
        $this->assertArrayNotHasKey('totaux', $secondaryData['effectifs_eleves']);
        $this->assertSame([
            'post_primaire' => ['filles' => 3, 'garcons' => 4, 'eleves' => 7],
            'secondaire' => ['filles' => 2, 'garcons' => 1, 'eleves' => 3],
            'total' => ['filles' => 5, 'garcons' => 5, 'eleves' => 10],
        ], $secondaryExportData['effectifs_edi']['totaux']);
        $this->assertArrayNotHasKey('totaux', $secondaryData['effectifs_edi']);
        $this->assertSame([
            'permanents' => ['femmes' => 3, 'hommes' => 5, 'total' => 8],
            'non_permanents' => ['femmes' => 1, 'hommes' => 0, 'total' => 1],
            'vacataires' => ['femmes' => 0, 'hommes' => 0, 'total' => 0],
            'total_pourvu' => ['femmes' => 4, 'hommes' => 5, 'total' => 9],
            'postes_a_pourvoir' => 2,
        ], $secondaryExportData['personnel_enseignant']['totaux']['public']);
        $this->assertArrayNotHasKey('totaux', $secondaryData['personnel_enseignant']);
        $this->assertSame([
            'fonctionnaire' => ['femmes' => 2, 'hommes' => 3, 'total' => 5],
            'snd' => ['femmes' => 1, 'hommes' => 0, 'total' => 1],
            'cooperant' => ['femmes' => 0, 'hommes' => 1, 'total' => 1],
            'benevole' => ['femmes' => 0, 'hommes' => 0, 'total' => 0],
            'contractuel_etablissement' => ['femmes' => 0, 'hommes' => 1, 'total' => 1],
            'autres' => ['femmes' => 0, 'hommes' => 0, 'total' => 0],
            'total_pourvu' => ['femmes' => 3, 'hommes' => 5, 'total' => 8],
            'postes_a_pourvoir' => 4,
        ], $secondaryExportData['personnel_administration']['totaux']['public']);
        $this->assertArrayNotHasKey('totaux_calcules', $secondaryData['personnel_administration']['public'][0]);
        $this->assertSame(
            ['femmes' => 6, 'hommes' => 7, 'total' => 13],
            $secondaryExportData['personnels_specifiques']['totaux']['public']['total'],
        );
        $this->assertArrayNotHasKey('totaux', $secondaryData['personnels_specifiques']);
        $this->assertSame(
            ['femmes' => 2, 'hommes' => 3, 'total' => 5],
            $secondaryExportData['personnels_appui_soutien']['totaux']['public']['agent_public']['total'],
        );
        $this->assertSame(
            ['femmes' => 2, 'hommes' => 3, 'total' => 5],
            $secondaryExportData['personnels_appui_soutien']['totaux']['public']['total']['total'],
        );
        $this->assertArrayNotHasKey('totaux', $secondaryData['personnels_appui_soutien']);

        $primaryExportData = $action->handle([
            'effectifs_eleves' => [
                'niveaux' => [
                    ['niveau' => 'CP1', 'classes_pedagogiques' => 2, 'filles' => 15, 'garcons' => 17, 'salles_classe' => 2],
                    ['niveau' => 'CP2', 'classes_pedagogiques' => 1, 'filles' => 12, 'garcons' => 14, 'salles_classe' => 1],
                ],
            ],
            'effectifs_edi' => [
                'niveaux' => [
                    ['niveau' => 'CP1', 'filles' => 1, 'garcons' => 2],
                    ['niveau' => 'CP2', 'filles' => 2, 'garcons' => 3],
                ],
            ],
        ], EtablissementType::Primaire);

        $this->assertSame([
            'classes' => 3,
            'filles' => 27,
            'garcons' => 31,
            'eleves' => 58,
            'salles_classe' => 3,
        ], $primaryExportData['effectifs_eleves']['totaux']);
        $this->assertSame([
            'filles' => 3,
            'garcons' => 5,
            'eleves' => 8,
        ], $primaryExportData['effectifs_edi']['totaux']);
    }

    public function test_pdf_template_renders_nested_report_values(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $report = $this->createReport($admin, AnnualReportStatus::Approved);

        $this->view('exports.annual-report', [
            'report' => $report->load(['etablissement', 'creator', 'events']),
        ])
            ->assertSee('OUV-REF-4242')
            ->assertSee('6e')
            ->assertSee('12')
            ->assertSee('16');
    }

    public function test_pdf_template_renders_columns_that_appear_after_the_first_list_row(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $report = $this->createReport($admin, AnnualReportStatus::Approved);
        $report->data = [
            'organisation_pedagogique' => [
                'emplois_du_temps' => [
                    ['niveau' => '6e', 'heures_dues' => 30],
                    ['classe' => '2nde A', 'heures_assurees' => 32],
                ],
            ],
        ];

        $this->view('exports.annual-report', [
            'report' => $report->load(['etablissement', 'creator', 'events']),
        ])
            ->assertSee('2nde A')
            ->assertSee('32');
    }

    public function test_assigned_agent_can_download_own_draft_as_pdf_and_word_document(): void
    {
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $report = $this->createReport($agent, AnnualReportStatus::Draft);
        $agent->etablissements()->attach($report->etablissement);

        $this->actingAs($agent)
            ->get(route('annual-reports.export.pdf', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload('rapport-rentree-2026-2027-ETB-001.pdf');

        $this->get(route('annual-reports.export.word', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->assertDownload('rapport-rentree-2026-2027-ETB-001.docx');
    }

    public function test_admin_cannot_export_a_draft_report_outside_their_workflow(): void
    {
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'organizational_function' => UserFunction::DirecteurDse,
        ]);
        $report = $this->createReport($admin, AnnualReportStatus::Draft);

        $this->actingAs($admin)
            ->get(route('annual-reports.export.pdf', $report))
            ->assertForbidden();
    }

    public function test_guest_cannot_download_an_approved_report(): void
    {
        $creator = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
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
                'identification' => [
                    'administrative_code' => 'ETB-001',
                    'opening_act_reference' => 'OUV-REF-4242',
                ],
                'effectifs_eleves' => [
                    'post_primaire' => [[
                        'niveau' => '6e',
                        'nombre_classes' => 2,
                        'filles' => 12,
                        'garcons' => 16,
                    ]],
                    'secondaire' => [[
                        'niveau' => '2nde',
                        'serie' => 'A',
                        'nombre_classes' => 1,
                        'filles' => 8,
                        'garcons' => 10,
                    ]],
                ],
                'effectifs_edi' => [
                    'post_primaire' => [[
                        'niveau' => '6e',
                        'filles' => 3,
                        'garcons' => 4,
                    ]],
                    'secondaire' => [[
                        'niveau' => '2nde',
                        'serie' => 'A',
                        'filles' => 2,
                        'garcons' => 1,
                    ]],
                ],
                'personnel_enseignant' => [
                    'public' => [[
                        'discipline' => 'Français',
                        'permanents' => ['femmes' => 3, 'hommes' => 5],
                        'non_permanents' => ['femmes' => 1, 'hommes' => 0],
                        'vacataires' => ['femmes' => 0, 'hommes' => 0],
                        'postes_a_pourvoir' => 2,
                    ]],
                    'prive' => [],
                ],
            ],
        ]);
    }
}
