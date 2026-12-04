<?php

namespace App\Actions;

use App\Models\TwoFactorRecoveryRequest;
use App\Models\User;
use App\Notifications\ConfirmTwoFactorRecovery;
use App\TwoFactorRecoveryStatus;
use App\UserRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ReviewTwoFactorRecoveryRequestAction
{
    public function handle(
        User $reviewer,
        TwoFactorRecoveryRequest $recoveryRequest,
        string $decision,
        ?string $reviewComment,
    ): TwoFactorRecoveryRequest {
        $updatedRequest = DB::transaction(function () use ($reviewer, $recoveryRequest, $decision, $reviewComment): TwoFactorRecoveryRequest {
            $lockedReviewer = User::query()
                ->whereKey($reviewer->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($lockedReviewer->role === UserRole::Superadmin && $lockedReviewer->is_active, 403);

            $lockedRequest = TwoFactorRecoveryRequest::query()
                ->whereKey($recoveryRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== TwoFactorRecoveryStatus::PendingReview) {
                throw new ConflictHttpException('Cette demande n’est plus en attente de validation.');
            }

            if ($lockedRequest->expires_at->isPast() && $decision !== 'reject') {
                throw new ConflictHttpException('Cette demande a expiré et ne peut plus être approuvée. Rejetez-la pour la clôturer.');
            }

            $target = User::query()->whereKey($lockedRequest->user_id)->lockForUpdate()->firstOrFail();
            $approved = $decision === 'approve'
                && $target->role === UserRole::Admin
                && $target->is_active
                && $target->email_verified_at !== null
                && strtolower($target->email) === strtolower($lockedRequest->account_email)
                && $target->two_factor_secret !== null
                && $target->two_factor_confirmed_at !== null;

            $lockedRequest->forceFill([
                'status' => $approved
                    ? TwoFactorRecoveryStatus::AwaitingConfirmation
                    : TwoFactorRecoveryStatus::Rejected,
                'reviewed_by' => $lockedReviewer->getKey(),
                'reviewed_at' => now(),
                'review_comment' => $reviewComment,
                'confirmation_expires_at' => $approved ? now()->addMinutes(30) : null,
            ])->save();

            $target->accessEvents()->create([
                'actor_id' => $lockedReviewer->getKey(),
                'action' => $approved ? '2fa_recovery_ok' : '2fa_recovery_no',
                'reason' => $reviewComment ?? 'Demande examinée par le Superadmin.',
                'changes' => [
                    'two_factor_recovery_request_id' => $lockedRequest->getKey(),
                    'status' => [
                        'from' => TwoFactorRecoveryStatus::PendingReview->value,
                        'to' => $lockedRequest->status->value,
                    ],
                ],
                'created_at' => now(),
            ]);

            return $lockedRequest->refresh();
        });

        if ($updatedRequest->status === TwoFactorRecoveryStatus::AwaitingConfirmation) {
            Notification::route('mail', $updatedRequest->account_email)
                ->notify(new ConfirmTwoFactorRecovery($updatedRequest));
        }

        return $updatedRequest;
    }
}
