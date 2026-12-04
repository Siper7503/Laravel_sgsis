<?php

namespace Tests\Feature;

use App\AccountRecoveryStatus;
use App\Models\AccountRecoveryRequest;
use App\Models\User;
use App\Notifications\VerifyAccountRecoveryContact;
use App\UserFunction;
use App\UserRole;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_request_returns_the_same_response_for_unknown_and_superadmin_accounts(): void
    {
        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $payload = [
            'requester_name' => 'Mohamed OUATTARA',
            'account_email' => 'unknown@example.test',
            'contact_email' => 'new-contact@example.test',
            'reason' => 'Je ne peux plus accéder à mon adresse enregistrée.',
        ];

        $unknownResponse = $this->postJson('/api/account-recovery-requests', $payload);
        $superadminResponse = $this->postJson('/api/account-recovery-requests', [
            ...$payload,
            'account_email' => $superadmin->email,
        ]);

        $unknownResponse->assertAccepted()->assertExactJson($superadminResponse->json());
        $unknownResponse->assertJsonMissingPath('data');
        $this->assertDatabaseCount('account_recovery_requests', 0);
    }

    public function test_public_request_creates_a_pending_recovery_without_disclosing_account_existence(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);

        $this->postJson('/api/account-recovery-requests', [
            'requester_name' => 'Nom de la personne',
            'account_email' => strtoupper($user->email),
            'contact_email' => 'new-contact@example.test',
            'reason' => 'Je ne peux plus accéder à mon adresse enregistrée.',
        ])->assertAccepted()
            ->assertJsonMissing(['email' => $user->email]);

        $this->assertDatabaseHas('account_recovery_requests', [
            'user_id' => $user->id,
            'account_email' => $user->email,
            'contact_email' => 'new-contact@example.test',
            'status' => AccountRecoveryStatus::PendingReview->value,
        ]);
        $this->assertDatabaseCount('user_access_events', 0);
    }

    public function test_admin_cannot_view_or_review_recovery_requests(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin]);
        $recoveryRequest = AccountRecoveryRequest::factory()->create();

        $this->actingAs($admin)
            ->getJson('/api/account-recovery-requests')
            ->assertForbidden();

        $this->actingAs($admin)
            ->postJson('/api/account-recovery-requests/'.$recoveryRequest->id.'/review', [
                'decision' => 'approve',
                'review_comment' => 'Identité vérifiée par appel officiel.',
            ])
            ->assertForbidden();
    }

    public function test_superadmin_recovery_request_list_uses_the_standard_pagination_envelope(): void
    {
        $superadmin = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $recoveryRequest = AccountRecoveryRequest::factory()->create();

        $this->actingAs($superadmin)
            ->getJson('/api/account-recovery-requests')
            ->assertOk()
            ->assertJsonPath('data.0.id', $recoveryRequest->id)
            ->assertJsonStructure(['data', 'current_page', 'links', 'per_page', 'total']);
    }

    public function test_superadmin_approval_sends_contact_verification_and_is_audited(): void
    {
        Notification::fake();
        $reviewer = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $recoveryRequest = AccountRecoveryRequest::factory()->create();

        $this->actingAs($reviewer)
            ->postJson('/api/account-recovery-requests/'.$recoveryRequest->id.'/review', [
                'decision' => 'approve',
                'review_comment' => 'Identité vérifiée par appel officiel.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', AccountRecoveryStatus::AwaitingContactVerification->value);

        $this->assertDatabaseHas('account_recovery_requests', [
            'id' => $recoveryRequest->id,
            'reviewed_by' => $reviewer->id,
            'status' => AccountRecoveryStatus::AwaitingContactVerification->value,
        ]);
        $this->assertDatabaseHas('user_access_events', [
            'user_id' => $recoveryRequest->user_id,
            'actor_id' => $reviewer->id,
            'action' => 'recovery_approved',
        ]);
        Notification::assertSentOnDemand(VerifyAccountRecoveryContact::class, function (
            VerifyAccountRecoveryContact $notification,
            array $channels,
            object $notifiable,
        ) use ($recoveryRequest): bool {
            return $notification->recoveryRequest->is($recoveryRequest)
                && in_array('mail', $channels, true)
                && $notifiable->routeNotificationFor('mail') === $recoveryRequest->contact_email;
        });
    }

    public function test_rejecting_a_request_does_not_send_a_message_to_the_proposed_contact(): void
    {
        Notification::fake();
        $reviewer = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $recoveryRequest = AccountRecoveryRequest::factory()->create();

        $this->actingAs($reviewer)
            ->postJson('/api/account-recovery-requests/'.$recoveryRequest->id.'/review', [
                'decision' => 'reject',
                'review_comment' => 'Les éléments de vérification ne concordent pas.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', AccountRecoveryStatus::Rejected->value);

        Notification::assertNothingSent();
        $this->assertDatabaseHas('user_access_events', [
            'user_id' => $recoveryRequest->user_id,
            'actor_id' => $reviewer->id,
            'action' => 'recovery_rejected',
        ]);
    }

    public function test_superadmin_can_resend_an_expired_contact_verification_link_while_request_is_open(): void
    {
        Notification::fake();
        $reviewer = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $recoveryRequest = AccountRecoveryRequest::factory()->create([
            'status' => AccountRecoveryStatus::AwaitingContactVerification,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now()->subHour(),
            'contact_verification_expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($reviewer)
            ->postJson('/api/account-recovery-requests/'.$recoveryRequest->id.'/resend-contact-verification')
            ->assertOk()
            ->assertJsonPath('data.status', AccountRecoveryStatus::AwaitingContactVerification->value);

        $this->assertTrue($recoveryRequest->fresh()->contact_verification_expires_at->isFuture());
        $this->assertDatabaseHas('user_access_events', [
            'user_id' => $recoveryRequest->user_id,
            'actor_id' => $reviewer->id,
            'action' => 'recovery_resent',
        ]);
        Notification::assertSentOnDemandTimes(VerifyAccountRecoveryContact::class, 1);
    }

    public function test_superadmin_can_cancel_approved_recovery_and_invalidate_its_signed_link(): void
    {
        $reviewer = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $recoveryRequest = AccountRecoveryRequest::factory()->create([
            'status' => AccountRecoveryStatus::AwaitingContactVerification,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_comment' => 'Identité vérifiée par appel officiel.',
            'contact_verification_expires_at' => now()->addMinutes(30),
        ]);
        $signedUrl = URL::temporarySignedRoute(
            'account-recovery.verify-contact',
            now()->addMinutes(30),
            ['accountRecoveryRequest' => $recoveryRequest->id],
        );

        $this->actingAs($reviewer)
            ->postJson('/api/account-recovery-requests/'.$recoveryRequest->id.'/cancel', [
                'cancellation_comment' => 'Signalement reçu, demande à suspendre.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', AccountRecoveryStatus::Cancelled->value);

        $this->getJson($signedUrl)->assertStatus(409);
        $this->postJson($signedUrl)->assertStatus(409);
        $this->assertDatabaseHas('account_recovery_requests', [
            'id' => $recoveryRequest->id,
            'cancelled_by' => $reviewer->id,
            'status' => AccountRecoveryStatus::Cancelled->value,
        ]);
        $this->assertDatabaseHas('user_access_events', [
            'user_id' => $recoveryRequest->user_id,
            'actor_id' => $reviewer->id,
            'action' => 'recovery_cancelled',
        ]);
    }

    public function test_signed_contact_verification_changes_email_rotates_credentials_and_sends_password_reset(): void
    {
        Notification::fake();
        $reviewer = User::factory()->withTwoFactor()->create(['role' => UserRole::Superadmin]);
        $user = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
            'password' => 'old-password',
            'session_version' => 4,
        ]);
        $token = $user->createToken('old-device')->accessToken;
        DB::table('passkeys')->insert([
            'user_id' => $user->id,
            'name' => 'Cle de test',
            'credential_id' => 'credential-recovery-test',
            'credential' => json_encode(['key' => 'test'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $recoveryRequest = AccountRecoveryRequest::factory()->create([
            'user_id' => $user->id,
            'account_email' => $user->email,
            'contact_email' => 'verified-new-contact@example.test',
            'status' => AccountRecoveryStatus::AwaitingContactVerification,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_comment' => 'Identité vérifiée par appel officiel.',
            'contact_verification_expires_at' => now()->addMinutes(30),
        ]);
        $signedUrl = URL::temporarySignedRoute(
            'account-recovery.verify-contact',
            now()->addMinutes(30),
            ['accountRecoveryRequest' => $recoveryRequest->id],
        );

        $this->getJson($signedUrl)
            ->assertOk()
            ->assertJsonPath('confirmation_required', true);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => $user->email,
            'session_version' => 4,
        ]);
        $this->assertDatabaseHas('account_recovery_requests', [
            'id' => $recoveryRequest->id,
            'status' => AccountRecoveryStatus::AwaitingContactVerification->value,
        ]);

        $this->postJson($signedUrl)
            ->assertOk()
            ->assertJsonPath('message', 'Adresse vérifiée. Un lien de définition d’un nouveau mot de passe a été envoyé à cette adresse.');

        $user->refresh();
        $this->assertSame('verified-new-contact@example.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(5, $user->session_version);
        $this->assertFalse(Hash::check('old-password', $user->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->getKey()]);
        $this->assertDatabaseMissing('passkeys', ['user_id' => $user->id]);
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertDatabaseHas('account_recovery_requests', [
            'id' => $recoveryRequest->id,
            'status' => AccountRecoveryStatus::Completed->value,
        ]);
        $this->assertDatabaseHas('user_access_events', [
            'user_id' => $user->id,
            'actor_id' => $reviewer->id,
            'action' => 'recovery_completed',
        ]);
        Notification::assertSentTo($user, ResetPassword::class);

        $this->getJson($signedUrl)->assertStatus(409);
    }

    public function test_invalid_signed_contact_verification_is_rejected_without_changing_the_account(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Agent,
            'organizational_function' => UserFunction::Proviseur,
        ]);
        $recoveryRequest = AccountRecoveryRequest::factory()->create([
            'user_id' => $user->id,
            'account_email' => $user->email,
            'status' => AccountRecoveryStatus::AwaitingContactVerification,
            'contact_verification_expires_at' => now()->addMinutes(30),
        ]);

        $this->getJson('/api/account-recovery-requests/'.$recoveryRequest->id.'/verify-contact')
            ->assertForbidden();

        $expiredSignedUrl = URL::temporarySignedRoute(
            'account-recovery.verify-contact',
            now()->subMinute(),
            ['accountRecoveryRequest' => $recoveryRequest->id],
        );
        $this->getJson($expiredSignedUrl)->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => $user->email,
            'session_version' => 1,
        ]);
        $this->assertDatabaseHas('account_recovery_requests', [
            'id' => $recoveryRequest->id,
            'status' => AccountRecoveryStatus::AwaitingContactVerification->value,
        ]);
    }
}
