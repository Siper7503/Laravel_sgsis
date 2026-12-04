<?php

namespace App\Actions;

use App\Models\TwoFactorRecoveryRequest;
use App\Models\User;
use App\TwoFactorRecoveryStatus;
use App\UserRole;
use Illuminate\Support\Facades\DB;

class CreateTwoFactorRecoveryRequestAction
{
    public function handle(string $email, string $reason): void
    {
        DB::transaction(function () use ($email, $reason): void {
            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [strtolower($email)])
                ->lockForUpdate()
                ->first();

            if (
                ! $user instanceof User
                || $user->role !== UserRole::Admin
                || ! $user->is_active
                || $user->email_verified_at === null
                || $user->two_factor_secret === null
                || $user->two_factor_confirmed_at === null
            ) {
                return;
            }

            $hasOpenRequest = TwoFactorRecoveryRequest::query()
                ->where('user_id', $user->getKey())
                ->whereIn('status', [
                    TwoFactorRecoveryStatus::PendingReview,
                    TwoFactorRecoveryStatus::AwaitingConfirmation,
                ])
                ->where('expires_at', '>', now())
                ->exists();

            if ($hasOpenRequest) {
                return;
            }

            $recoveryRequest = TwoFactorRecoveryRequest::query()->create([
                'user_id' => $user->getKey(),
                'account_email' => $user->email,
                'reason' => $reason,
                'status' => TwoFactorRecoveryStatus::PendingReview,
                'expires_at' => now()->addDays(7),
            ]);

            $user->accessEvents()->create([
                'actor_id' => $user->getKey(),
                'action' => '2fa_recovery_start',
                'reason' => $reason,
                'changes' => [
                    'two_factor_recovery_request_id' => $recoveryRequest->getKey(),
                    'status' => TwoFactorRecoveryStatus::PendingReview->value,
                ],
                'created_at' => now(),
            ]);
        });
    }
}
