<?php

namespace Tests\Feature;

use App\Models\TwoFactorRecoveryRequest;
use App\Models\User;
use App\Notifications\ConfirmTwoFactorRecovery;
use App\TwoFactorRecoveryStatus;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TwoFactorRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_requests_do_not_disclose_ineligible_accounts(): void
    {
        $superadmin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Superadmin,
            'email' => 'root@example.test',
            'email_verified_at' => now(),
        ]);

        $unknownResponse = $this->postJson('/api/two-factor-recovery-requests', [
            'account_email' => 'unknown@example.test',
            'reason' => 'I lost access to my authenticator device.',
        ]);

        $superadminResponse = $this->postJson('/api/two-factor-recovery-requests', [
            'account_email' => $superadmin->email,
            'reason' => 'I lost access to my authenticator device.',
        ]);

        $unknownResponse->assertAccepted()->assertExactJson($superadminResponse->json());
        $this->assertDatabaseCount('two_factor_recovery_requests', 0);
    }

    public function test_active_verified_admin_can_request_recovery_without_duplicates(): void
    {
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'email' => 'admin@example.test',
            'email_verified_at' => now(),
        ]);
        $payload = [
            'account_email' => strtoupper($admin->email),
            'reason' => 'I lost access to my authenticator device.',
        ];

        $this->postJson('/api/two-factor-recovery-requests', $payload)->assertAccepted();
        $this->postJson('/api/two-factor-recovery-requests', $payload)->assertAccepted();

        $this->assertDatabaseCount('two_factor_recovery_requests', 1);
        $this->assertDatabaseHas('two_factor_recovery_requests', [
            'user_id' => $admin->getKey(),
            'account_email' => $admin->email,
            'status' => TwoFactorRecoveryStatus::PendingReview->value,
        ]);
        $this->assertDatabaseHas('user_access_events', [
            'user_id' => $admin->getKey(),
            'actor_id' => $admin->getKey(),
            'action' => '2fa_recovery_start',
        ]);
    }

    public function test_agent_cannot_create_an_admin_two_factor_recovery_request(): void
    {
        $agent = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Agent,
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/two-factor-recovery-requests', [
            'account_email' => $agent->email,
            'reason' => 'I lost access to my authenticator device.',
        ])->assertAccepted();

        $this->assertDatabaseCount('two_factor_recovery_requests', 0);
    }

    public function test_only_superadmin_can_review_and_approval_sends_signed_confirmation(): void
    {
        Notification::fake();
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'email_verified_at' => now(),
        ]);
        $recoveryRequest = TwoFactorRecoveryRequest::factory()->create([
            'user_id' => $admin->getKey(),
            'account_email' => $admin->email,
        ]);
        $reviewPayload = ['decision' => 'approve'];
        $otherAdmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);

        $this->actingAs($otherAdmin)->postJson(
            "/api/two-factor-recovery-requests/{$recoveryRequest->getKey()}/review",
            $reviewPayload,
        )->assertForbidden();

        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $this->actingAs($superadmin)->postJson(
            "/api/two-factor-recovery-requests/{$recoveryRequest->getKey()}/review",
            $reviewPayload,
        )->assertOk()->assertJsonPath('data.status', TwoFactorRecoveryStatus::AwaitingConfirmation->value);

        $recoveryRequest->refresh();
        $this->assertSame($superadmin->getKey(), $recoveryRequest->reviewed_by);
        $this->assertNotNull($recoveryRequest->confirmation_expires_at);
        Notification::assertSentOnDemand(ConfirmTwoFactorRecovery::class);
    }

    public function test_superadmin_can_reject_a_request_without_sending_a_confirmation_link(): void
    {
        Notification::fake();
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'email_verified_at' => now(),
        ]);
        $recoveryRequest = TwoFactorRecoveryRequest::factory()->create([
            'user_id' => $admin->getKey(),
            'account_email' => $admin->email,
        ]);
        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);

        $this->actingAs($superadmin)->postJson(
            "/api/two-factor-recovery-requests/{$recoveryRequest->getKey()}/review",
            ['decision' => 'reject', 'review_comment' => 'Identity could not be verified.'],
        )->assertOk()->assertJsonPath('data.status', TwoFactorRecoveryStatus::Rejected->value);

        $this->assertSame(TwoFactorRecoveryStatus::Rejected, $recoveryRequest->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_confirmation_requires_password_and_revokes_old_credentials(): void
    {
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
            'email' => 'admin@example.test',
            'email_verified_at' => now(),
            'password' => 'Correct-password-123!',
        ]);
        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $token = $admin->createToken('before recovery');
        DB::table('passkeys')->insert([
            'user_id' => $admin->getKey(),
            'name' => 'Existing device',
            'credential_id' => 'credential-before-recovery',
            'credential' => json_encode(['test' => true], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $recoveryRequest = TwoFactorRecoveryRequest::factory()->create([
            'user_id' => $admin->getKey(),
            'account_email' => $admin->email,
            'status' => TwoFactorRecoveryStatus::AwaitingConfirmation,
            'reviewed_by' => $superadmin->getKey(),
            'reviewed_at' => now(),
            'confirmation_expires_at' => now()->addMinutes(30),
        ]);
        $signedUrl = URL::temporarySignedRoute(
            'two-factor-recovery.confirm',
            $recoveryRequest->confirmation_expires_at,
            ['twoFactorRecoveryRequest' => $recoveryRequest->getKey()],
        );

        $this->getJson($signedUrl)->assertOk()->assertJsonPath('confirmation_required', true);
        $this->postJson($signedUrl, ['password' => 'incorrect-password'])->assertUnprocessable();
        $this->assertSame(TwoFactorRecoveryStatus::AwaitingConfirmation, $recoveryRequest->fresh()->status);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->accessToken->getKey()]);

        $this->postJson($signedUrl, ['password' => 'Correct-password-123!'])->assertOk();

        $admin->refresh();
        $this->assertNull($admin->two_factor_secret);
        $this->assertNull($admin->two_factor_recovery_codes);
        $this->assertNull($admin->two_factor_confirmed_at);
        $this->assertSame(2, $admin->session_version);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('passkeys', 0);
        $this->assertSame(TwoFactorRecoveryStatus::Completed, $recoveryRequest->fresh()->status);
        $this->assertDatabaseHas('user_access_events', [
            'user_id' => $admin->getKey(),
            'actor_id' => $admin->getKey(),
            'action' => '2fa_recovery_done',
        ]);

        $this->postJson($signedUrl, ['password' => 'Correct-password-123!'])->assertConflict();
    }
}
