<?php

namespace Tests\Feature;

use App\Models\AnnualReport;
use App\Models\AnnualReportEvent;
use App\Models\Etablissement;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EtablissementAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{UserRole}>
     */
    public static function administrativeRoles(): array
    {
        return [
            'admin' => [UserRole::Admin],
            'superadmin' => [UserRole::Superadmin],
        ];
    }

    public function test_admin_map_search_returns_all_matching_geolocated_establishments(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $matching = Etablissement::factory()->create([
            'nom' => 'École de Karpala',
            'arrondissement' => 'Bogodogo',
            'type' => 'primaire',
            'latitude' => 12.34,
            'longitude' => -1.52,
            'email' => 'private@example.com',
        ]);
        Etablissement::factory()->create([
            'nom' => 'Établissement secondaire de Karpala',
            'arrondissement' => 'Bogodogo',
            'type' => 'primaire',
            'actif' => false,
        ]);
        Etablissement::factory()->create([
            'nom' => 'École sans position',
            'latitude' => null,
            'longitude' => null,
        ]);

        $this->actingAs($admin)
            ->getJson('/api/etablissements/map?q=karpala&arrondissement=Bogodogo&type=primaire')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $matching->id)
            ->assertJsonPath('data.0.latitude', 12.34)
            ->assertJsonPath('data.0.longitude', -1.52)
            ->assertJsonMissing(['email' => 'private@example.com']);
    }

    public function test_usager_map_only_returns_active_geolocated_establishments(): void
    {
        $usager = User::factory()->create(['role' => UserRole::Usager]);
        $active = Etablissement::factory()->create(['nom' => 'École active']);
        Etablissement::factory()->create(['nom' => 'École inactive', 'actif' => false]);
        Etablissement::factory()->create([
            'nom' => 'École sans position',
            'latitude' => null,
            'longitude' => null,
        ]);

        $this->actingAs($usager)
            ->getJson('/api/etablissements/map')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);
    }

    public function test_usager_establishment_list_excludes_inactive_records(): void
    {
        $usager = User::factory()->create(['role' => UserRole::Usager]);
        $active = Etablissement::factory()->create(['actif' => true]);
        Etablissement::factory()->create(['actif' => false]);

        $this->actingAs($usager)
            ->getJson('/api/etablissements')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);
    }

    public function test_admin_must_set_establishment_status(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->postJson('/api/etablissements', [
                'code' => 'ETB-STATUS-001',
                'nom' => 'École sans statut',
                'type' => 'primaire',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('statut');
    }

    #[DataProvider('administrativeRoles')]
    public function test_administrators_can_create_an_establishment_without_an_email(UserRole $role): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => $role]);

        $this->actingAs($admin)
            ->postJson('/api/etablissements', [
                'code' => 'ETB-001',
                'nom' => 'École de test',
                'type' => 'primaire',
                'statut' => 'public',
                'email' => '',
            ])
            ->assertCreated()
            ->assertJsonPath('data.statut', 'public')
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.longitude', null);

        $this->assertDatabaseHas('etablissements', [
            'code' => 'ETB-001',
            'email' => null,
            'latitude' => null,
            'longitude' => null,
        ]);
    }

    public function test_admin_must_provide_both_coordinates_together(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->postJson('/api/etablissements', [
                'code' => 'ETB-003',
                'nom' => 'École de test',
                'type' => 'primaire',
                'statut' => 'public',
                'latitude' => 12.34,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('longitude');

        $this->assertDatabaseMissing('etablissements', ['code' => 'ETB-003']);
    }

    public function test_admin_can_create_an_establishment_with_valid_coordinates(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->postJson('/api/etablissements', [
                'code' => 'ETB-002',
                'nom' => 'École de test',
                'type' => 'primaire',
                'statut' => 'public',
                'latitude' => 12.34,
                'longitude' => -1.52,
            ])
            ->assertCreated()
            ->assertJsonPath('data.latitude', 12.34)
            ->assertJsonPath('data.longitude', -1.52);

        $this->assertDatabaseHas('etablissements', [
            'code' => 'ETB-002',
            'latitude' => 12.34,
            'longitude' => -1.52,
        ]);
    }

    public function test_admin_can_review_establishment_audit_history_but_agent_cannot(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $agent = User::factory()->create(['role' => UserRole::Agent]);

        $etablissementId = $this->actingAs($admin)
            ->postJson('/api/etablissements', [
                'code' => 'ETB-AUDIT-001',
                'nom' => 'Etablissement suivi',
                'type' => 'secondaire',
                'statut' => 'public',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->putJson('/api/etablissements/'.$etablissementId, [
            'telephone' => '+226 70 00 00 00',
        ])->assertOk();

        $this->getJson('/api/etablissement-events?etablissement_id='.$etablissementId)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.action', 'updated')
            ->assertJsonPath('data.0.actor.id', $admin->id)
            ->assertJsonPath('data.0.changes.telephone.to', '+226 70 00 00 00')
            ->assertJsonPath('data.1.action', 'created')
            ->assertJsonPath('data.1.etablissement_snapshot.code', 'ETB-AUDIT-001');

        $this->actingAs($agent)
            ->getJson('/api/etablissement-events?etablissement_id='.$etablissementId)
            ->assertForbidden();
    }

    public function test_deletion_keeps_establishment_audit_history(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $etablissement = Etablissement::factory()->create(['nom' => 'Etablissement supprime']);

        $this->actingAs($admin)
            ->deleteJson('/api/etablissements/'.$etablissement->id)
            ->assertOk();

        $this->getJson('/api/etablissement-events?etablissement_id='.$etablissement->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'deleted')
            ->assertJsonPath('data.0.etablissement_snapshot.nom', 'Etablissement supprime');

        $this->assertDatabaseHas('etablissement_events', [
            'etablissement_id' => $etablissement->id,
            'action' => 'deleted',
        ]);
    }

    public function test_admin_cannot_update_only_one_coordinate(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $etablissement = Etablissement::factory()->create([
            'latitude' => 12.0,
            'longitude' => -1.0,
        ]);

        $this->actingAs($admin)
            ->putJson('/api/etablissements/'.$etablissement->id, ['latitude' => 13.0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('longitude');

        $this->assertDatabaseHas('etablissements', [
            'id' => $etablissement->id,
            'latitude' => 12.0,
            'longitude' => -1.0,
        ]);
    }

    public function test_agent_can_be_assigned_to_an_establishment_without_coordinates(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create([
            'type' => 'secondaire',
            'latitude' => null,
            'longitude' => null,
        ]);

        $this->actingAs($admin)
            ->postJson('/api/etablissements/'.$etablissement->id.'/agents/'.$agent->id)
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/etablissements/'.$etablissement->id.'/agents/'.$agent->id)
            ->assertCreated();

        $this->assertDatabaseHas('etablissement_agent', [
            'etablissement_id' => $etablissement->id,
            'agent_id' => $agent->id,
        ]);
        $this->assertDatabaseCount('etablissement_events', 1);
        $this->assertDatabaseHas('etablissement_events', [
            'etablissement_id' => $etablissement->id,
            'action' => 'agent_assigned',
        ]);
    }

    public function test_admin_can_remove_an_agent_assignment_when_legacy_establishment_has_no_coordinates(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $etablissement = Etablissement::factory()->create([
            'type' => 'secondaire',
            'latitude' => null,
            'longitude' => null,
        ]);
        $etablissement->agents()->attach($agent);

        $this->actingAs($admin)
            ->deleteJson('/api/etablissements/'.$etablissement->id.'/agents/'.$agent->id)
            ->assertOk();

        $this->assertDatabaseMissing('etablissement_agent', [
            'etablissement_id' => $etablissement->id,
            'agent_id' => $agent->id,
        ]);
    }

    public function test_agent_cannot_change_establishment_coordinates(): void
    {
        $agent = User::factory()->create(['role' => UserRole::Agent]);
        $etablissement = Etablissement::factory()->create();
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->putJson('/api/etablissements/'.$etablissement->id, [
                'latitude' => 12.34,
                'longitude' => -1.52,
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('etablissements', [
            'id' => $etablissement->id,
            'latitude' => $etablissement->latitude,
            'longitude' => $etablissement->longitude,
        ]);
    }

    public function test_usager_can_list_establishments_but_cannot_create_them(): void
    {
        $usager = User::factory()->create(['role' => UserRole::Usager]);
        Etablissement::factory()->count(2)->create();

        $this->actingAs($usager)
            ->getJson('/api/etablissements')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($usager)
            ->postJson('/api/etablissements', [
                'code' => 'ETB-001',
                'nom' => 'Ecole Exemple',
                'type' => 'primaire',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('etablissements', ['code' => 'ETB-001']);
    }

    public function test_agent_can_update_only_contact_details_for_assigned_establishments(): void
    {
        $agent = User::factory()->create(['role' => UserRole::Agent]);
        $assigned = Etablissement::factory()->create();
        $unassigned = Etablissement::factory()->create();
        $agent->etablissements()->attach($assigned);

        $this->actingAs($agent)
            ->getJson('/api/etablissements')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $assigned->id);

        $this->actingAs($agent)
            ->getJson('/api/etablissements/'.$unassigned->id)
            ->assertNotFound();

        $this->actingAs($agent)
            ->putJson('/api/etablissements/'.$assigned->id, [
                'adresse' => 'Secteur 12, rue 4',
                'telephone' => '+226 70 00 00 00',
                'email' => 'ecole@example.com',
            ])
            ->assertOk();

        $this->assertDatabaseHas('etablissements', [
            'id' => $assigned->id,
            'adresse' => 'Secteur 12, rue 4',
            'telephone' => '+226 70 00 00 00',
            'email' => 'ecole@example.com',
        ]);

        $this->actingAs($agent)
            ->putJson('/api/etablissements/'.$assigned->id, ['nom' => 'Nom modifié'])
            ->assertForbidden();

        $this->assertDatabaseHas('etablissements', [
            'id' => $assigned->id,
            'nom' => $assigned->nom,
        ]);

        $this->actingAs($agent)
            ->putJson('/api/etablissements/'.$unassigned->id, ['nom' => 'Interdit'])
            ->assertNotFound();
    }

    public function test_agent_cannot_delete_an_assigned_establishment(): void
    {
        $agent = User::factory()->create(['role' => UserRole::Agent]);
        $etablissement = Etablissement::factory()->create();
        $agent->etablissements()->attach($etablissement);

        $this->actingAs($agent)
            ->deleteJson('/api/etablissements/'.$etablissement->id)
            ->assertForbidden();

        $this->assertModelExists($etablissement);
    }

    public function test_admin_cannot_delete_establishment_with_reports_or_their_history(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $etablissement = Etablissement::factory()->create();
        $creator = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
        ]);
        $report = AnnualReport::create([
            'etablissement_id' => $etablissement->id,
            'created_by' => $creator->id,
            'school_year' => '2026-2027',
            'report_type' => 'rentree',
            'form_version' => 1,
            'status' => 'approved',
            'data' => [],
        ]);
        $event = AnnualReportEvent::create([
            'annual_report_id' => $report->id,
            'actor_id' => $creator->id,
            'action' => 'approved',
            'from_status' => 'submitted_to_dgss',
            'to_status' => 'approved',
        ]);

        $this->actingAs($admin)
            ->deleteJson('/api/etablissements/'.$etablissement->id)
            ->assertConflict()
            ->assertJsonPath(
                'message',
                'Cet établissement ne peut pas être supprimé, car il possède des rapports annuels. Désactivez-le pour conserver son historique.',
            );

        $this->assertModelExists($etablissement);
        $this->assertModelExists($report);
        $this->assertModelExists($event);
    }
}
