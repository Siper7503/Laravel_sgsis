<?php

namespace App\Actions;

use App\Models\User;
use App\Notifications\EmailTwoFactorLoginCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class PrivilegedEmailTwoFactorChallengeAction
{
    private const CODE_LIFETIME_MINUTES = 10;

    private const MAX_ATTEMPTS = 5;

    public function sendCode(User $user, string $challengeId): void
    {
        $code = sprintf('%06d', random_int(0, 999999));
        $expiresAt = now()->addMinutes(self::CODE_LIFETIME_MINUTES);

        $user->notify(new EmailTwoFactorLoginCode($code));

        Cache::put(self::cacheKey($user->id, $challengeId), [
            'code_hash' => $this->hashCode($code),
            'attempts' => 0,
            'expires_at' => $expiresAt->getTimestamp(),
        ], $expiresAt);
    }

    public function verifyCode(User $user, string $challengeId, string $code): void
    {
        $cacheKey = self::cacheKey($user->id, $challengeId);

        Cache::lock($cacheKey.':lock', 10)->block(5, function () use ($cacheKey, $code): void {
            $challenge = Cache::get($cacheKey);

            if (! is_array($challenge)) {
                $this->rejectCode();
            }

            $codeHash = $challenge['code_hash'] ?? null;
            $attempts = $challenge['attempts'] ?? null;
            $expiresAt = $challenge['expires_at'] ?? null;

            if (
                ! is_string($codeHash)
                || ! is_int($attempts)
                || ! is_int($expiresAt)
                || $expiresAt <= now()->getTimestamp()
                || $attempts >= self::MAX_ATTEMPTS
            ) {
                Cache::forget($cacheKey);
                $this->rejectCode();
            }

            if (! hash_equals($codeHash, $this->hashCode($code))) {
                $attempts++;

                if ($attempts >= self::MAX_ATTEMPTS) {
                    Cache::forget($cacheKey);
                } else {
                    $challenge['attempts'] = $attempts;
                    Cache::put($cacheKey, $challenge, max(1, $expiresAt - now()->getTimestamp()));
                }

                $this->rejectCode();
            }

            Cache::forget($cacheKey);
        });
    }

    public static function cacheKey(int $userId, string $challengeId): string
    {
        return 'web-login-email-otp:'.$userId.':'.hash('sha256', $challengeId);
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function rejectCode(): never
    {
        throw ValidationException::withMessages([
            'code' => ['Le code est invalide ou expiré. Demandez-en un nouveau.'],
        ]);
    }
}
