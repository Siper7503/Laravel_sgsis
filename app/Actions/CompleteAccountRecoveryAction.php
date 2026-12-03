<?php

namespace App\Actions;

use App\AccountRecoveryStatus;
use App\Models\AccountRecoveryRequest as RecoveryRequest;
use App\Models\User;
use App\UserRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CompleteAccountRecoveryAction
{
    public function handle(RecoveryRequest $recoveryRequest): User
    {
        return DB::transaction(function () use ($recoveryRequest): User {
            $lockedRequest = RecoveryRequest::query()
                ->whereKey($recoveryRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedRequest->status !== AccountRecoveryStatus::AwaitingContactVerification
                || $lockedRequest->expires_at->isPast()
                || $lockedRequest->contact_verification_expires_at?->isPast() !== false
                || $lockedRequest->reviewed_by === null
            ) {
                throw new ConflictHttpException('Ce lien de récupération est expiré ou a déjà été utilisé.');
            }

            $user = User::query()->whereKey($lockedRequest->user_id)->lockForUpdate()->firstOrFail();
            $emailInUse = User::query()
                ->whereRaw('LOWER(email) = ?', [strtolower($lockedRequest->contact_email)])
                ->where('id', '!=', $user->getKey())
                ->exists();

            if (
                strtolower($user->email) !== strtolower($lockedRequest->account_email)
                || ! $user->is_active
                || $user->role === UserRole::Superadmin
                || $emailInUse
            ) {
                throw new ConflictHttpException('La récupération ne peut pas être finalisée. Contactez un administrateur.');
            }

            $previousEmail = $user->email;
            $previousSessionVersion = $user->session_version;
            $twoFactorWasEnabled = $user->two_factor_confirmed_at !== null;
            $removedPasskeys = $user->passkeys()->count();
            Password::broker()->deleteToken($user);
            $user->forceFill([
                'email' => $lockedRequest->contact_email,
                'email_verified_at' => now(),
                'password' => Str::random(64),
                'remember_token' => Str::random(60),
                'session_version' => $previousSessionVersion + 1,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();
            $user->tokens()->delete();
            $user->passkeys()->delete();

            $lockedRequest->forceFill([
                'status' => AccountRecoveryStatus::Completed,
                'contact_verified_at' => now(),
                'completed_at' => now(),
            ])->save();

            $user->accessEvents()->create([
                'actor_id' => $lockedRequest->reviewed_by,
                'action' => 'recovery_completed',
                'reason' => 'Adresse vérifiée après approbation de la récupération par un Superadmin.',
                'changes' => [
                    'email' => ['from' => $previousEmail, 'to' => $user->email],
                    'session_version' => [
                        'from' => $previousSessionVersion,
                        'to' => $user->session_version,
                    ],
                    'two_factor_enabled' => ['from' => $twoFactorWasEnabled, 'to' => false],
                    'passkeys_removed' => $removedPasskeys,
                ],
                'created_at' => now(),
            ]);

            return $user->refresh();
        });
    }
}
