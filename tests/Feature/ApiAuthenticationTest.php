<?php

namespace Tests\Feature;

use App\Models\User;
use App\UserRole;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_active_user_can_issue_use_and_revoke_an_api_token(): void
    {
        $user = User::factory()->create();

        $loginResponse = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk()
            ->assertJsonStructure(['message', 'user', 'token', 'token_type'])
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonMissingPath('user.session_version')
            ->assertJsonMissingPath('user.created_at')
            ->assertJsonMissingPath('user.email_verified_at');

        $token = $loginResponse->json('token');

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonMissingPath('user.session_version')
            ->assertJsonMissingPath('user.updated_at');

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_api_login_accepts_email_with_different_letter_case(): void
    {
        $user = User::factory()->create(['email' => 'agent@example.com']);

        $this->postJson('/api/login', [
            'email' => 'AGENT@EXAMPLE.COM',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_database_rejects_duplicate_email_addresses_with_different_case(): void
    {
        User::factory()->create(['email' => 'agent@example.com']);

        $this->expectException(QueryException::class);

        User::factory()->create(['email' => 'AGENT@EXAMPLE.COM']);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'incorrect-password',
        ])->assertUnprocessable();
    }

    public function test_inactive_account_cannot_issue_an_api_token(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_unverified_account_cannot_issue_an_api_token(): void
    {
        $user = User::factory()->unverified()->create();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_admin_must_confirm_two_factor_before_receiving_an_api_token(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->postJson('/api/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'two_factor_setup_required')
            ->assertJsonPath('setup_url', route('security.edit'))
            ->assertJsonMissingPath('token');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_existing_privileged_api_tokens_are_revoked_when_two_factor_is_missing(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::Superadmin]);
        $superadmin->createToken('legacy-token');

        $this->actingAs($superadmin, 'sanctum')
            ->getJson('/api/user')
            ->assertForbidden()
            ->assertJsonPath('code', 'two_factor_setup_required');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_api_login_requires_a_two_factor_code_before_issuing_a_token(): void
    {
        $recoveryCode = 'unique-recovery-code';
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt('test-secret'),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode([$recoveryCode], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $challengeToken = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])
            ->assertAccepted()
            ->assertJsonPath('two_factor_required', true)
            ->assertJsonMissingPath('token')
            ->json('challenge_token');

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->postJson('/api/two-factor-challenge', [
            'challenge_token' => $challengeToken,
            'code' => '123456',
            'recovery_code' => $recoveryCode,
        ])->assertUnprocessable();

        $this->postJson('/api/two-factor-challenge', [
            'challenge_token' => $challengeToken,
            'recovery_code' => $recoveryCode,
        ])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonStructure(['token', 'token_type']);

        $this->postJson('/api/two-factor-challenge', [
            'challenge_token' => $challengeToken,
            'recovery_code' => $recoveryCode,
        ])->assertUnprocessable();
    }

    public function test_api_two_factor_challenge_accepts_a_totp_code(): void
    {
        $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode([], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $challengeToken = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertAccepted()->json('challenge_token');

        $code = (new Google2FA)->getCurrentOtp($secret);

        $this->postJson('/api/two-factor-challenge', [
            'challenge_token' => $challengeToken,
            'code' => $code,
        ])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonStructure(['token']);
    }

    public function test_api_two_factor_challenge_is_invalidated_after_five_failed_attempts(): void
    {
        $recoveryCode = 'unique-recovery-code';
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt('test-secret'),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode([$recoveryCode], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $challengeToken = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertAccepted()->json('challenge_token');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/two-factor-challenge', [
                'challenge_token' => $challengeToken,
                'recovery_code' => 'incorrect-recovery-code',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/two-factor-challenge', [
            'challenge_token' => $challengeToken,
            'recovery_code' => $recoveryCode,
        ])->assertUnprocessable();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_enabling_two_factor_revokes_existing_api_tokens(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('mobile-client')->accessToken;

        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt('test-secret'),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode([], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->getKey()]);
    }

    public function test_api_login_is_rate_limited(): void
    {
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'incorrect-password',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'incorrect-password',
        ])->assertTooManyRequests();
    }

    public function test_guests_cannot_access_protected_api_routes(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
        $this->getJson('/api/etablissements')->assertUnauthorized();
    }
}
