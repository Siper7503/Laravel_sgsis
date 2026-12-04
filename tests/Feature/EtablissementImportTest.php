<?php

namespace Tests\Feature;

use App\Models\Etablissement;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class EtablissementImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_preview_csv_without_creating_establishments(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->post('/api/etablissements/import', [
                'file' => UploadedFile::fake()->createWithContent(
                    'etablissements.csv',
                    "code,nom,type,statut,arrondissement\nECO-001,École A,primaire,public,Ouaga 1\nECO-002,Lycée B,secondaire,prive,Ouaga 2",
                ),
            ])
            ->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.dry_run', true)
            ->assertJsonPath('data.total_rows', 2)
            ->assertJsonPath('data.created_count', 0)
            ->assertJsonCount(2, 'data.preview');

        $this->assertDatabaseCount('etablissements', 0);
        $this->assertDatabaseCount('etablissement_events', 0);
    }

    public function test_admin_can_import_csv_and_each_establishment_is_audited(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->post('/api/etablissements/import', [
                'dry_run' => '0',
                'file' => UploadedFile::fake()->createWithContent(
                    'etablissements.csv',
                    "code;nom;type;statut;actif\nECO-001;École A;primaire;public;oui\nECO-002;Lycée B;secondaire;prive;non",
                ),
            ])
            ->assertCreated()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.created_count', 2)
            ->assertJsonPath('data.dry_run', false);

        $this->assertDatabaseCount('etablissements', 2);
        $this->assertDatabaseCount('etablissement_events', 2);
        $this->assertDatabaseHas('etablissements', [
            'code' => 'ECO-001',
            'actif' => true,
        ]);
        $this->assertDatabaseHas('etablissements', [
            'code' => 'ECO-002',
            'actif' => false,
        ]);
    }

    public function test_invalid_import_does_not_create_any_establishment(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        Etablissement::factory()->create(['code' => 'ECO-001']);

        $this->actingAs($admin)
            ->post('/api/etablissements/import', [
                'dry_run' => '0',
                'file' => UploadedFile::fake()->createWithContent(
                    'etablissements.csv',
                    "code,nom,type,statut\nECO-002,École valide,primaire,public\nECO-001,Déjà présente,primaire,public\nECO-003,Lycée invalide,lycee,prive",
                ),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.created_count', 0)
            ->assertJsonPath('data.error_count', 2);

        $this->assertDatabaseCount('etablissements', 1);
        $this->assertDatabaseCount('etablissement_events', 0);
    }

    public function test_agent_cannot_use_the_bulk_import_endpoint(): void
    {
        $agent = User::factory()->create(['role' => UserRole::Agent]);

        $this->actingAs($agent)
            ->post('/api/etablissements/import', [
                'file' => UploadedFile::fake()->createWithContent(
                    'etablissements.csv',
                    "code,nom,type,statut\nECO-001,École A,primaire,public",
                ),
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('etablissements', 0);
    }

    public function test_superadmin_can_preview_xlsx_uploads(): void
    {
        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $path = tempnam(sys_get_temp_dir(), 'sgsis-xlsx-');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['code', 'nom', 'type', 'statut']));
        $writer->addRow(Row::fromValues(['ECO-001', 'École A', 'primaire', 'public']));
        $writer->close();

        try {
            $contents = file_get_contents($path);
            $this->assertNotFalse($contents);
            $upload = UploadedFile::fake()->createWithContent('etablissements.xlsx', $contents);

            $this->actingAs($superadmin)
                ->post('/api/etablissements/import', ['file' => $upload])
                ->assertOk()
                ->assertJsonPath('data.valid', true)
                ->assertJsonPath('data.total_rows', 1);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }

        $this->assertDatabaseCount('etablissements', 0);
    }
}
