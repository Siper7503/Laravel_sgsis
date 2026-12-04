<?php

namespace App\Actions;

use App\Models\TwoFactorRecoveryRequest;
use App\Models\User;
use App\TwoFactorRecoveryStatus;
use App\UserRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CompleteTwoFactorRecoveryAction
{
    public function handle(TwoFactorRecoveryRequest $recoveryRequest, string $password): User
    {
        return DB::transaction(function () use ($recoveryRequest, $password): User {
            $lockedRequest = TwoFactorRecoveryRequest::query()
                ->whereKey($recoveryRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedRequest->status !== TwoFactorRecoveryStatus::AwaitingConfirmation
                || $lockedRequest->expires_at->isPast()
                || $lockedRequest->confirmation_expires_at?->isPast() !== false
                || $lockedRequest->reviewed_by === null
            ) {
                throw new ConflictHttpException('Ce lien de récupération est expiré ou a déjà été utilisé.');
            }

            $user = User::query()->whereKey($lockedRequest->user_id)->lockForUpdate()->firstOrFail();

            if (
                $user->role !== UserRole::Admin
                || ! $user->is_active
                || $user->email_verified_at === null
                || strtolower($user->email) !== strtolower($lockedRequest->account_email)
                || $user->two_factor_secret === null
                || $user->two_factor_confirmed_at === null
            ) {
                throw new ConflictHttpException('Le compte ne remplit plus les conditions de récupération.');
            }

            if (! Hash::check($password, $user->password)) {
                throw ValidationException::withMessages([
                    'password' => 'Le mot de passe actuel est incorrect.',
                ]);
            }

            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'session_version' => $user->session_version + 1,
            ])->save();
            $user->passkeys()->delete();
            $user->tokens()->delete();

            $lockedRequest->forceFill([
                'status' => TwoFactorRecoveryStatus::Completed,
                'completed_at' => now(),
            ])->save();

            $user->accessEvents()->create([
                'actor_id' => $user->getKey(),
                'action' => '2fa_recovery_done',
                'reason' => 'Réinitialisation du second facteur après approbation du Superadmin.',
                'changes' => [
                    'two_factor_recovery_request_id' => $lockedRequest->getKey(),
                    'two_factor' => 'reset',
                    'passkeys_removed' => true,
                    'sessions_invalidated' => true,
                ],
                'created_at' => now(),
            ]);

            return $user;
        });
    }
}
