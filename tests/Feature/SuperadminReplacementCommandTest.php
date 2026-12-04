<?php

namespace Tests\Feature;

use App\Models\User;
use App\UserRole;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SuperadminReplacementCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_replacement_retires_the_old_account_and_preserves_audit_references(): void
    {
        Notification::fake();
        $existingSuperadmin = User::factory()->withTwoFactor()->create([
            'name' => 'Provisional Superadmin',
            'email' => 'provisional@example.test',
            'role' => UserRole::Superadmin,
            'is_active' => true,
        ]);
        $existingSuperadmin->createToken('old admin session');
        DB::table('passkeys')->insert([
            'user_id' => $existingSuperadmin->getKey(),
            'name' => 'Old admin device',
            'credential_id' => 'old-admin-credential',
            'credential' => json_encode(['test' => true], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('sgsis:replace-superadmin provisional@example.test')
            ->expectsQuestion('Type the existing superadmin email to confirm', 'provisional@example.test')
            ->expectsQuestion('Replacement full name', 'Real Superadmin')
            ->expectsQuestion('Replacement email address', 'real.admin@example.test')
            ->expectsQuestion('Replacement password', 'SecurePass123!')
            ->expectsQuestion('Confirm replacement password', 'SecurePass123!')
            ->assertSuccessful();

        $existingSuperadmin->refresh();
        $this->assertSame(UserRole::Usager, $existingSuperadmin->role);
        $this->assertFalse($existingSuperadmin->is_active);
        $this->assertNull($existingSuperadmin->two_factor_secret);
        $this->assertNull($existingSuperadmin->two_factor_recovery_codes);
        $this->assertSame(2, $existingSuperadmin->session_version);
        $this->assertDatabaseHas('users', [
            'email' => 'real.admin@example.test',
            'role' => UserRole::Superadmin->value,
            'is_active' => true,
            'email_verified_at' => null,
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('passkeys', 0);
        $this->assertDatabaseHas('user_access_events', [
            'user_id' => $existingSuperadmin->getKey(),
            'actor_id' => $existingSuperadmin->getKey(),
            'action' => 'superadmin_replaced',
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $existingSuperadmin->getKey(),
            'name' => 'Provisional Superadmin',
        ]);
        Notification::assertSentTo(
            User::query()->where('email', 'real.admin@example.test')->firstOrFail(),
            VerifyEmail::class,
        );
    }

    public function test_replacement_stops_when_the_operator_does_not_confirm_the_old_email(): void
    {
        $existingSuperadmin = User::factory()->create([
            'email' => 'provisional@example.test',
            'role' => UserRole::Superadmin,
        ]);

        $this->artisan('sgsis:replace-superadmin provisional@example.test')
            ->expectsQuestion('Type the existing superadmin email to confirm', 'wrong@example.test')
            ->assertFailed();

        $this->assertSame(UserRole::Superadmin, $existingSuperadmin->fresh()->role);
        $this->assertDatabaseCount('users', 1);
    }
}
