<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

class CompleteApiTwoFactorChallengeAction
{
    private const MAX_ATTEMPTS = 5;

    public function handle(string $challengeToken, ?string $code, ?string $recoveryCode): User
    {
        $challengeKey = self::cacheKey($challengeToken);

        return Cache::lock($challengeKey.':lock', 10)->block(5, function () use ($challengeKey, $code, $recoveryCode): User {
            $challenge = Cache::get($challengeKey);

            if (! is_array($challenge)) {
                $this->rejectChallenge();
            }

            $userId = $challenge['user_id'] ?? null;
            $expiresAt = $challenge['expires_at'] ?? null;
            $attempts = $challenge['attempts'] ?? null;

            if (! is_int($userId) || ! is_int($expiresAt) || ! is_int($attempts) || $expiresAt <= now()->timestamp || $attempts >= self::MAX_ATTEMPTS) {
                Cache::forget($challengeKey);
                $this->rejectChallenge();
            }

            $user = User::query()->find($userId);

            if (! $user instanceof User || ! $user->is_active || ! $user->hasVerifiedEmail() || ! $user->hasEnabledTwoFactorAuthentication()) {
                Cache::forget($challengeKey);
                $this->rejectChallenge();
            }

            $isValid = $code !== null
                ? $this->verifyAuthenticatorCode($user, $code)
                : $this->consumeRecoveryCode($user, $recoveryCode ?? '');

            if (! $isValid) {
                $attempts++;

                if ($attempts >= self::MAX_ATTEMPTS) {
                    Cache::forget($challengeKey);
                } else {
                    $challenge['attempts'] = $attempts;
                    Cache::put($challengeKey, $challenge, max(1, $expiresAt - now()->getTimestamp()));
                }

                $this->rejectChallenge();
            }

            Cache::forget($challengeKey);

            return $user;
        });
    }

    public static function cacheKey(string $challengeToken): string
    {
        return 'api-login-two-factor:'.hash('sha256', $challengeToken);
    }

    private function verifyAuthenticatorCode(User $user, string $code): bool
    {
        if ($user->two_factor_secret === null) {
            return false;
        }

        $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);

        return is_string($secret)
            && app(TwoFactorAuthenticationProvider::class)->verify($secret, $code);
    }

    private function consumeRecoveryCode(User $user, string $recoveryCode): bool
    {
        return DB::transaction(function () use ($user, $recoveryCode): bool {
            $lockedUser = User::query()->lockForUpdate()->find($user->getKey());

            if (! $lockedUser instanceof User || ! $lockedUser->hasEnabledTwoFactorAuthentication()) {
                return false;
            }

            $codes = $lockedUser->recoveryCodes();
            $recoveryCode = trim($recoveryCode);

            if (! in_array($recoveryCode, $codes, true)) {
                return false;
            }

            $lockedUser->replaceRecoveryCode($recoveryCode);

            return true;
        });
    }

    private function rejectChallenge(): never
    {
        throw ValidationException::withMessages([
            'challenge_token' => ['Le code est invalide ou le défi de connexion a expiré. Recommencez la connexion.'],
        ]);
    }
}
