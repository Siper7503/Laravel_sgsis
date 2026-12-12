<?php

namespace Tests\Feature;

use App\Actions\ReplaceSuperadminAction;
use App\Models\User;
use App\UserRole;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class SuperadminReplacementCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_emergency_replacement_requires_flag_and_exact_confirmation_for_operational_account(): void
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

        $this->artisan('sgsis:replace-superadmin provisional@example.test --emergency')
            ->expectsQuestion('Type the existing superadmin email to confirm', 'provisional@example.test')
            ->expectsQuestion('Type "REMPLACER LE SUPERADMIN ACTIF" to confirm', 'REMPLACER LE SUPERADMIN ACTIF')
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
            'actor_id' => null,
            'actor_type' => 'console',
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

    public function test_provisional_replacement_does_not_require_emergency_option(): void
    {
        Notification::fake();
        $existingSuperadmin = User::factory()->unverified()->create([
            'email' => 'provisional@example.test',
            'role' => UserRole::Superadmin,
        ]);

        $this->artisan('sgsis:replace-superadmin provisional@example.test')
            ->expectsQuestion('Type the existing superadmin email to confirm', 'provisional@example.test')
            ->expectsQuestion('Replacement full name', 'Real Superadmin')
            ->expectsQuestion('Replacement email address', 'real.admin@example.test')
            ->expectsQuestion('Replacement password', 'SecurePass123!')
            ->expectsQuestion('Confirm replacement password', 'SecurePass123!')
            ->assertSuccessful();

        $this->assertFalse($existingSuperadmin->fresh()->is_active);
        $this->assertDatabaseHas('users', [
            'email' => 'real.admin@example.test',
            'role' => UserRole::Superadmin->value,
            'email_verified_at' => null,
        ]);
        Notification::assertSentTo(
            User::query()->where('email', 'real.admin@example.test')->firstOrFail(),
            VerifyEmail::class,
        );
    }

    public function test_operational_replacement_fails_without_emergency_option(): void
    {
        $existingSuperadmin = User::factory()->withTwoFactor()->create([
            'email' => 'operational@example.test',
            'role' => UserRole::Superadmin,
        ]);

        $this->artisan('sgsis:replace-superadmin operational@example.test')
            ->expectsOutputToContain('Use --emergency to continue; no changes were made.')
            ->assertFailed();

        $this->assertSame(UserRole::Superadmin, $existingSuperadmin->fresh()->role);
        $this->assertTrue($existingSuperadmin->fresh()->is_active);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_access_events', 0);
    }

    public function test_action_rejects_operational_replacement_without_emergency_authorization(): void
    {
        $existingSuperadmin = User::factory()->withTwoFactor()->create([
            'email' => 'operational@example.test',
            'role' => UserRole::Superadmin,
        ]);

        try {
            app(ReplaceSuperadminAction::class)->handle(
                $existingSuperadmin,
                'Replacement Superadmin',
                'replacement@example.test',
                'SecurePass123!',
            );

            $this->fail('An operational Superadmin must not be replaced without emergency authorization.');
        } catch (ConflictHttpException) {
            $this->assertSame(UserRole::Superadmin, $existingSuperadmin->fresh()->role);
            $this->assertDatabaseCount('users', 1);
            $this->assertDatabaseCount('user_access_events', 0);
        }
    }

    public function test_emergency_replacement_stops_when_the_phrase_is_incorrect(): void
    {
        $existingSuperadmin = User::factory()->withTwoFactor()->create([
            'email' => 'operational@example.test',
            'role' => UserRole::Superadmin,
        ]);

        $this->artisan('sgsis:replace-superadmin operational@example.test --emergency')
            ->expectsQuestion('Type the existing superadmin email to confirm', 'operational@example.test')
            ->expectsQuestion('Type "REMPLACER LE SUPERADMIN ACTIF" to confirm', 'REMPLACER SUPERADMIN')
            ->assertFailed();

        $this->assertSame(UserRole::Superadmin, $existingSuperadmin->fresh()->role);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_access_events', 0);
    }

    public function test_smtp_failure_reports_that_replacement_is_complete_and_can_be_retried_from_verification_page(): void
    {
        $this->mock(Dispatcher::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new TransportException('SMTP unavailable'));

        $existingSuperadmin = User::factory()->unverified()->create([
            'email' => 'provisional@example.test',
            'role' => UserRole::Superadmin,
        ]);

        $this->artisan('sgsis:replace-superadmin provisional@example.test')
            ->expectsQuestion('Type the existing superadmin email to confirm', 'provisional@example.test')
            ->expectsQuestion('Replacement full name', 'Real Superadmin')
            ->expectsQuestion('Replacement email address', 'real.admin@example.test')
            ->expectsQuestion('Replacement password', 'SecurePass123!')
            ->expectsQuestion('Confirm replacement password', 'SecurePass123!')
            ->expectsOutputToContain('Replacement is complete, but the verification email could not be sent.')
            ->assertFailed();

        $this->assertFalse($existingSuperadmin->fresh()->is_active);
        $this->assertDatabaseHas('users', [
            'email' => 'real.admin@example.test',
            'role' => UserRole::Superadmin->value,
            'email_verified_at' => null,
        ]);
        $this->assertDatabaseHas('user_access_events', [
            'user_id' => $existingSuperadmin->getKey(),
            'actor_id' => null,
            'actor_type' => 'console',
            'action' => 'superadmin_replaced',
        ]);
    }

    public function test_replacement_stops_when_the_operator_does_not_confirm_the_old_email(): void
    {
        $existingSuperadmin = User::factory()->unverified()->create([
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
