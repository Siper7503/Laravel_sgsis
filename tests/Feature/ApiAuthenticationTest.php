<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
