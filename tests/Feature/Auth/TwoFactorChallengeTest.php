<?php

namespace Tests\Feature\Auth;

use App\Actions\PrivilegedEmailTwoFactorChallengeAction;
use App\Models\User;
use App\Notifications\EmailTwoFactorLoginCode;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorChallengeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
    }

    public function test_two_factor_challenge_redirects_to_login_when_not_authenticated(): void
    {
        $response = $this->get(route('two-factor.login'));

        $response->assertRedirect(route('login'));
    }

    public function test_two_factor_challenge_can_be_rendered(): void
    {
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->get(route('two-factor.login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/two-factor-challenge')
                ->where('canUseEmailOtp', false),
            );
    }

    public function test_admin_can_choose_email_code_at_web_two_factor_challenge(): void
    {
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
        ]);

        $this->withSession(['login.id' => $admin->id])
            ->get(route('two-factor.login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/two-factor-challenge')
                ->where('canUseEmailOtp', true),
            );
    }

    public function test_admin_can_request_a_web_login_code_by_email(): void
    {
        Notification::fake();
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
        ]);

        $this->startTwoFactorChallenge($admin);

        $this->post(route('two-factor.email.send'))
            ->assertRedirect();

        $this->post(route('two-factor.email.send'))
            ->assertTooManyRequests();

        Notification::assertSentTo($admin, EmailTwoFactorLoginCode::class);
    }

    public function test_email_login_notification_contains_the_code_and_expiry(): void
    {
        $notification = new EmailTwoFactorLoginCode('012345');
        $message = $notification->toMail(User::factory()->make());

        $this->assertContains('Votre code de connexion est : 012345', $message->introLines);
        $this->assertContains(
            'Ce code expire dans 10 minutes et ne peut être utilisé qu’une seule fois.',
            $message->introLines,
        );
    }

    public function test_superadmin_can_request_a_web_login_code_by_email(): void
    {
        Notification::fake();
        $superadmin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Superadmin,
        ]);

        $this->startTwoFactorChallenge($superadmin);

        $this->post(route('two-factor.email.send'))
            ->assertRedirect();

        Notification::assertSentTo($superadmin, EmailTwoFactorLoginCode::class);
    }

    public function test_admin_can_authenticate_once_with_a_valid_email_login_code(): void
    {
        Notification::fake();
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
        ]);

        $this->startTwoFactorChallenge($admin);

        $response = $this->post(route('two-factor.email.send'))
            ->assertRedirect();
        $response->assertSessionHas('login.email_otp_challenge_id');
        $challengeId = session('login.email_otp_challenge_id');
        $this->assertIsString($challengeId);

        $notification = Notification::sent($admin, EmailTwoFactorLoginCode::class)->first();
        $this->assertNotNull($notification);
        $cacheKey = PrivilegedEmailTwoFactorChallengeAction::cacheKey($admin->id, $challengeId);
        $this->assertTrue(Cache::has($cacheKey));

        $this->post(route('two-factor.email.verify'), [
            'code' => $notification->code,
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($admin);
        $this->assertFalse(Cache::has($cacheKey));
    }

    public function test_usager_cannot_request_an_email_login_code(): void
    {
        Notification::fake();
        $user = User::factory()->withTwoFactor()->create();

        $this->withSession(['login.id' => $user->id])
            ->post(route('two-factor.email.send'))
            ->assertNotFound();

        Notification::assertNothingSent();
    }

    public function test_privileged_user_with_unverified_email_cannot_request_a_login_code(): void
    {
        Notification::fake();
        $admin = User::factory()->unverified()->withTwoFactor()->create([
            'role' => UserRole::Admin,
        ]);

        $this->withSession(['login.id' => $admin->id])
            ->post(route('two-factor.email.send'))
            ->assertRedirect(route('login'));

        Notification::assertNothingSent();
    }

    public function test_agent_cannot_request_an_email_login_code(): void
    {
        Notification::fake();
        $agent = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Agent,
        ]);

        $this->withSession(['login.id' => $agent->id])
            ->post(route('two-factor.email.send'))
            ->assertNotFound();

        Notification::assertNothingSent();
    }

    public function test_invalid_email_login_code_does_not_authenticate_the_user(): void
    {
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
        ]);

        $this->startTwoFactorChallenge($admin);

        $this->post(route('two-factor.email.verify'), [
            'code' => '123456',
        ])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_email_login_code_expires_after_ten_minutes(): void
    {
        Notification::fake();
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
        ]);

        $this->startTwoFactorChallenge($admin);

        $this->post(route('two-factor.email.send'))
            ->assertRedirect();

        $notification = Notification::sent($admin, EmailTwoFactorLoginCode::class)->first();
        $this->assertNotNull($notification);

        $this->travel(11)->minutes();

        $this->post(route('two-factor.email.verify'), [
            'code' => $notification->code,
        ])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_email_login_code_is_invalidated_after_five_failed_attempts(): void
    {
        Notification::fake();
        $admin = User::factory()->withTwoFactor()->create([
            'role' => UserRole::Admin,
        ]);

        $this->startTwoFactorChallenge($admin);

        $response = $this->post(route('two-factor.email.send'))
            ->assertRedirect();
        $response->assertSessionHas('login.email_otp_challenge_id');
        $challengeId = session('login.email_otp_challenge_id');
        $this->assertIsString($challengeId);

        $notification = Notification::sent($admin, EmailTwoFactorLoginCode::class)->first();
        $this->assertNotNull($notification);
        $invalidCode = $notification->code === '000000' ? '000001' : '000000';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('two-factor.email.verify'), [
                'code' => $invalidCode,
            ])->assertSessionHasErrors('code');
        }

        $this->assertGuest();
        $this->assertFalse(Cache::has(
            PrivilegedEmailTwoFactorChallengeAction::cacheKey($admin->id, $challengeId),
        ));
    }

    public function test_privileged_user_can_still_authenticate_with_an_authenticator_code(): void
    {
        $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $admin->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode([], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->startTwoFactorChallenge($admin);

        $this->post(route('two-factor.login'), [
            'code' => (new Google2FA)->getCurrentOtp($secret),
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($admin);
    }

    private function startTwoFactorChallenge(User $user): void
    {
        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.login'));
    }
}
