<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configureAuthentication();
    }

    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $email = Str::lower($request->string(Fortify::username())->toString());
            $password = $request->input('password');
            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if (
                $user instanceof User
                && $user->is_active
                && is_string($password)
                && Hash::check($password, $user->password)
            ) {
                return $user;
            }

            return null;
        });
    }

    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(function (Request $request) {
            $userId = filter_var($request->session()->get('login.id'), FILTER_VALIDATE_INT);
            $user = $userId === false ? null : User::query()->find($userId);

            return Inertia::render('auth/two-factor-challenge', [
                'canUseEmailOtp' => $user instanceof User
                    && $user->role->requiresTwoFactorAuthentication()
                    && $user->is_active
                    && $user->hasVerifiedEmail()
                    && $user->hasEnabledTwoFactorAuthentication(),
            ]);
        });

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('two-factor-email-send', function (Request $request) {
            $userId = filter_var($request->session()->get('login.id'), FILTER_VALIDATE_INT);
            $limiterKey = $userId === false
                ? 'ip:'.$request->ip()
                : 'user:'.$userId;

            return [
                Limit::perMinute(1)->by('two-factor-email-send:minute:'.$limiterKey),
                Limit::perHour(5)->by('two-factor-email-send:hour:'.$limiterKey),
            ];
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(
                Str::lower($request->input(Fortify::username())).'|'.$request->ip(),
            );

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('api-login', function (Request $request) {
            $email = Str::transliterate(Str::lower((string) $request->input('email')));
            $ip = $request->ip();

            return [
                Limit::perMinute(5)->by('api-login:email:'.$email.'|'.$ip),
                Limit::perMinute(30)->by('api-login:ip:'.$ip),
            ];
        });

        RateLimiter::for('api-two-factor', function (Request $request) {
            $challengeTokenHash = hash('sha256', (string) $request->input('challenge_token'));
            $ip = $request->ip();

            return [
                Limit::perMinute(10)->by('api-two-factor:challenge:'.$challengeTokenHash),
                Limit::perMinute(30)->by('api-two-factor:ip:'.$ip),
            ];
        });

        RateLimiter::for('account-recovery', function (Request $request) {
            $email = strtolower(trim((string) $request->input('account_email')));
            $ip = (string) $request->ip();

            return [
                Limit::perHour(3)->by('account-recovery:email:'.hash('sha256', $email)),
                Limit::perHour(10)->by('account-recovery:ip:'.$ip),
            ];
        });

        RateLimiter::for('account-recovery-contact', function (Request $request) {
            return Limit::perMinute(5)->by('account-recovery-contact:'.$request->ip());
        });

    }
}
