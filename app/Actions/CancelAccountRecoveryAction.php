<?php

namespace App\Actions;

use App\AccountRecoveryStatus;
use App\Models\AccountRecoveryRequest as RecoveryRequest;
use App\Models\User;
use App\UserRole;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CancelAccountRecoveryAction
{
    public function handle(User $actor, RecoveryRequest $recoveryRequest, string $comment): RecoveryRequest
    {
        return DB::transaction(function () use ($actor, $recoveryRequest, $comment): RecoveryRequest {
            $lockedActor = User::query()
                ->whereKey($actor->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($lockedActor->role === UserRole::Superadmin && $lockedActor->is_active, 403);

            $lockedRequest = RecoveryRequest::query()
                ->whereKey($recoveryRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== AccountRecoveryStatus::AwaitingContactVerification) {
                throw new ConflictHttpException('Seule une récupération approuvée peut être annulée.');
            }

            $lockedRequest->forceFill([
                'status' => AccountRecoveryStatus::Cancelled,
                'cancelled_by' => $lockedActor->getKey(),
                'cancelled_at' => now(),
                'cancellation_comment' => $comment,
            ])->save();

            $lockedRequest->user->accessEvents()->create([
                'actor_id' => $lockedActor->getKey(),
                'action' => 'recovery_cancelled',
                'reason' => $comment,
                'changes' => [
                    'recovery_request_status' => [
                        'from' => AccountRecoveryStatus::AwaitingContactVerification->value,
                        'to' => AccountRecoveryStatus::Cancelled->value,
                    ],
                ],
                'created_at' => now(),
            ]);

            return $lockedRequest->refresh();
        });
    }
}
