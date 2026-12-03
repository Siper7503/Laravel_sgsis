<?php

namespace App\Actions;

use App\AccountRecoveryStatus;
use App\Models\AccountRecoveryRequest as RecoveryRequest;
use App\Models\User;
use App\Notifications\VerifyAccountRecoveryContact;
use App\UserRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ReviewAccountRecoveryAction
{
    public function handle(
        User $reviewer,
        RecoveryRequest $recoveryRequest,
        string $decision,
        string $reviewComment,
    ): RecoveryRequest {
        $updatedRequest = DB::transaction(function () use ($reviewer, $recoveryRequest, $decision, $reviewComment): RecoveryRequest {
            $lockedReviewer = User::query()
                ->whereKey($reviewer->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($lockedReviewer->role === UserRole::Superadmin && $lockedReviewer->is_active, 403);

            $lockedRequest = RecoveryRequest::query()
                ->whereKey($recoveryRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== AccountRecoveryStatus::PendingReview || $lockedRequest->expires_at->isPast()) {
                throw new ConflictHttpException('Cette demande n’est plus en attente de validation.');
            }

            $target = User::query()->whereKey($lockedRequest->user_id)->lockForUpdate()->firstOrFail();

            if (
                strtolower($target->email) !== strtolower($lockedRequest->account_email)
                || ! $target->is_active
                || $target->role === UserRole::Superadmin
            ) {
                $decision = 'reject';
            }

            $approved = $decision === 'approve';
            $lockedRequest->forceFill([
                'status' => $approved
                    ? AccountRecoveryStatus::AwaitingContactVerification
                    : AccountRecoveryStatus::Rejected,
                'reviewed_by' => $lockedReviewer->getKey(),
                'reviewed_at' => now(),
                'review_comment' => $reviewComment,
                'contact_verification_expires_at' => $approved ? now()->addMinutes(30) : null,
            ])->save();

            $target->accessEvents()->create([
                'actor_id' => $lockedReviewer->getKey(),
                'action' => $approved ? 'recovery_approved' : 'recovery_rejected',
                'reason' => $reviewComment,
                'changes' => [
                    'recovery_request_status' => [
                        'from' => AccountRecoveryStatus::PendingReview->value,
                        'to' => $lockedRequest->status->value,
                    ],
                ],
                'created_at' => now(),
            ]);

            return $lockedRequest->refresh();
        });

        if ($updatedRequest->status === AccountRecoveryStatus::AwaitingContactVerification) {
            Notification::route('mail', $updatedRequest->contact_email)
                ->notify(new VerifyAccountRecoveryContact($updatedRequest));
        }

        return $updatedRequest;
    }
}
