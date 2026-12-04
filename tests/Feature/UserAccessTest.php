<?php

namespace Tests\Feature;

use App\Actions\ChangeUserAccessAction;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_list_only_agents_and_usagers_and_filter_the_results(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $usager = User::factory()->create(['role' => UserRole::Usager]);
        $otherAdmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);

        $this->actingAs($admin)
            ->getJson('/api/users?role=agent&is_active=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $agent->id)
            ->assertJsonPath('data.0.role', UserRole::Agent->value);

        $this->actingAs($admin)
            ->getJson('/api/users')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['id' => $otherAdmin->id])
            ->assertJsonMissing(['id' => $superadmin->id]);
    }

    public function test_superadmin_can_suspend_agent_revoking_tokens_and_recording_the_reason(): void
    {
        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $accessToken = $agent->createToken('agent-device')->accessToken;

        $this->actingAs($superadmin)
            ->patchJson('/api/users/'.$agent->id.'/access', [
                'is_active' => false,
                'reason' => 'Fin de fonction dans la structure.',
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('users', [
            'id' => $agent->id,
            'is_active' => false,
            'session_version' => 2,
        ]);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $accessToken->getKey(),
        ]);
        $this->assertDatabaseHas('user_access_events', [
            'user_id' => $agent->id,
            'actor_id' => $superadmin->id,
            'action' => 'suspended',
            'reason' => 'Fin de fonction dans la structure.',
        ]);

        $this->actingAs($superadmin)
            ->getJson('/api/users/'.$agent->id.'/access-events')
            ->assertOk()
            ->assertJsonPath('data.0.actor.id', $superadmin->id)
            ->assertJsonPath('data.0.reason', 'Fin de fonction dans la structure.')
            ->assertJsonStructure(['data', 'current_page', 'links', 'per_page', 'total']);
    }

    public function test_admin_can_reactivate_an_agent_and_each_change_is_audited(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::DirecteurEcole,
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->patchJson('/api/users/'.$agent->id.'/access', [
                'is_active' => true,
                'reason' => 'Affectation confirmee.',
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('users', [
            'id' => $agent->id,
            'is_active' => true,
            'session_version' => 2,
        ]);
        $this->assertDatabaseHas('user_access_events', [
            'user_id' => $agent->id,
            'actor_id' => $admin->id,
            'action' => 'reactivated',
            'reason' => 'Affectation confirmee.',
        ]);
    }

    public function test_admin_cannot_change_an_admin_or_superadmin_account(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $otherAdmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);

        foreach ([$otherAdmin, $superadmin] as $target) {
            $this->actingAs($admin)
                ->patchJson('/api/users/'.$target->id.'/access', [
                    'is_active' => false,
                    'reason' => 'Suspension demandee.',
                ])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('user_access_events', 0);
    }

    public function test_administrator_cannot_suspend_their_own_account(): void
    {
        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);

        $this->actingAs($superadmin)
            ->patchJson('/api/users/'.$superadmin->id.'/access', [
                'is_active' => false,
                'reason' => 'Suspension demandee.',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $superadmin->id,
            'is_active' => true,
        ]);
    }

    public function test_superadmin_cannot_suspend_another_superadmin_account(): void
    {
        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $otherSuperadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);

        $this->actingAs($superadmin)
            ->patchJson('/api/users/'.$otherSuperadmin->id.'/access', [
                'is_active' => false,
                'reason' => 'Suspension demandee.',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $otherSuperadmin->id,
            'is_active' => true,
        ]);
    }

    public function test_reactivation_does_not_restore_a_session_from_before_suspension(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);

        $this->actingAs($agent)
            ->get('/settings/profile')
            ->assertOk();

        $changeAccess = app(ChangeUserAccessAction::class);
        $changeAccess->handle($admin, $agent, false, 'Suspension temporaire.');
        $changeAccess->handle($admin, $agent, true, 'Reprise de fonction.');
        $agent->refresh();

        $this->get('/settings/profile')
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame(3, $agent->session_version);
    }

    public function test_access_change_requires_a_reason(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $agent = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);

        $this->actingAs($admin)
            ->patchJson('/api/users/'.$agent->id.'/access', ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->assertDatabaseHas('users', [
            'id' => $agent->id,
            'is_active' => true,
        ]);
    }
}
