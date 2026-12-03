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

class ResendAccountRecoveryContactAction
{
    public function handle(User $reviewer, RecoveryRequest $recoveryRequest): RecoveryRequest
    {
        $updatedRequest = DB::transaction(function () use ($reviewer, $recoveryRequest): RecoveryRequest {
            $lockedReviewer = User::query()
                ->whereKey($reviewer->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($lockedReviewer->role === UserRole::Superadmin && $lockedReviewer->is_active, 403);

            $lockedRequest = RecoveryRequest::query()
                ->whereKey($recoveryRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedRequest->status !== AccountRecoveryStatus::AwaitingContactVerification
                || $lockedRequest->expires_at->isPast()
            ) {
                throw new ConflictHttpException('Cette demande ne peut plus recevoir de lien de vérification.');
            }

            $previousExpiry = $lockedRequest->contact_verification_expires_at;
            $lockedRequest->forceFill([
                'contact_verification_expires_at' => now()->addMinutes(30),
            ])->save();

            $lockedRequest->user->accessEvents()->create([
                'actor_id' => $lockedReviewer->getKey(),
                'action' => 'recovery_resent',
                'reason' => 'Renvoi du lien de vérification de la récupération.',
                'changes' => [
                    'contact_verification_expires_at' => [
                        'from' => $previousExpiry,
                        'to' => $lockedRequest->contact_verification_expires_at,
                    ],
                ],
                'created_at' => now(),
            ]);

            return $lockedRequest->refresh();
        });

        Notification::route('mail', $updatedRequest->contact_email)
            ->notify(new VerifyAccountRecoveryContact($updatedRequest));

        return $updatedRequest;
    }
}
