<?php

namespace App\Http\Controllers\Api;

use App\AccountRecoveryStatus;
use App\Actions\CancelAccountRecoveryAction;
use App\Actions\CompleteAccountRecoveryAction;
use App\Actions\ResendAccountRecoveryContactAction;
use App\Actions\ReviewAccountRecoveryAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelAccountRecoveryRequest as CancelRequest;
use App\Http\Requests\ReviewAccountRecoveryRequest as ReviewRequest;
use App\Http\Requests\StoreAccountRecoveryRequest as StoreRequest;
use App\Models\AccountRecoveryRequest as RecoveryRequest;
use App\Models\User;
use App\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class AccountRecoveryController extends Controller
{
    public function store(StoreRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$validated['account_email']])
            ->first();

        if (
            $user instanceof User
            && $user->is_active
            && in_array($user->role, [UserRole::Admin, UserRole::Agent, UserRole::Usager], true)
        ) {
            RecoveryRequest::query()->create([
                'user_id' => $user->getKey(),
                'requester_name' => $validated['requester_name'],
                'account_email' => $user->email,
                'contact_email' => $validated['contact_email'],
                'reason' => $validated['reason'],
                'status' => AccountRecoveryStatus::PendingReview,
                'expires_at' => now()->addDays(7),
            ]);
        }

        return response()->json([
            'message' => 'Si les informations correspondent à un compte pouvant être récupéré, une demande sera examinée par l’administration.',
        ], 202);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user() instanceof User && $request->user()->role === UserRole::Superadmin, 403);

        $validated = $request->validate([
            'status' => ['sometimes', 'string', 'in:pending_review,awaiting_contact_verification,completed,rejected,cancelled'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $requests = RecoveryRequest::query()
            ->with(['user:id,name,email,role,organizational_function', 'reviewer:id,name', 'canceller:id,name'])
            ->when(
                isset($validated['status']),
                fn ($query) => $query->where('status', $validated['status']),
                fn ($query) => $query
                    ->where('status', AccountRecoveryStatus::PendingReview)
                    ->where('expires_at', '>', now()),
            )
            ->latest('created_at')
            ->paginate($validated['per_page'] ?? 20);

        return response()->json(['data' => $requests]);
    }

    public function review(
        ReviewRequest $request,
        RecoveryRequest $accountRecoveryRequest,
        ReviewAccountRecoveryAction $reviewAction,
    ): JsonResponse {
        $reviewer = $request->user();
        abort_unless($reviewer instanceof User, 401);

        $updatedRequest = $reviewAction->handle(
            $reviewer,
            $accountRecoveryRequest,
            $request->validated('decision'),
            $request->validated('review_comment'),
        );

        return response()->json([
            'message' => $updatedRequest->status === AccountRecoveryStatus::AwaitingContactVerification
                ? 'Demande approuvée. Un lien de vérification a été envoyé au nouveau courriel.'
                : 'Demande rejetée.',
            'data' => [
                'id' => $updatedRequest->getKey(),
                'status' => $updatedRequest->status->value,
                'reviewed_at' => $updatedRequest->reviewed_at,
                'contact_verification_expires_at' => $updatedRequest->contact_verification_expires_at,
            ],
        ]);
    }

    public function resendContactVerification(
        Request $request,
        RecoveryRequest $accountRecoveryRequest,
        ResendAccountRecoveryContactAction $resendAction,
    ): JsonResponse {
        $reviewer = $request->user();
        abort_unless($reviewer instanceof User, 401);

        $updatedRequest = $resendAction->handle($reviewer, $accountRecoveryRequest);

        return response()->json([
            'message' => 'Un nouveau lien de vérification a été envoyé au contact proposé.',
            'data' => [
                'id' => $updatedRequest->getKey(),
                'status' => $updatedRequest->status->value,
                'contact_verification_expires_at' => $updatedRequest->contact_verification_expires_at,
            ],
        ]);
    }

    public function cancel(
        CancelRequest $request,
        RecoveryRequest $accountRecoveryRequest,
        CancelAccountRecoveryAction $cancelAction,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $cancelledRequest = $cancelAction->handle(
            $actor,
            $accountRecoveryRequest,
            $request->validated('cancellation_comment'),
        );

        return response()->json([
            'message' => 'Demande de récupération annulée. Son lien de vérification ne peut plus être utilisé.',
            'data' => [
                'id' => $cancelledRequest->getKey(),
                'status' => $cancelledRequest->status->value,
                'cancelled_at' => $cancelledRequest->cancelled_at,
            ],
        ]);
    }

    public function verifyContact(Request $request, RecoveryRequest $accountRecoveryRequest): JsonResponse
    {
        abort_unless($request->hasValidSignature(), 403, 'Lien de vérification invalide ou expiré.');

        abort_unless(
            $accountRecoveryRequest->status === AccountRecoveryStatus::AwaitingContactVerification
                && $accountRecoveryRequest->expires_at->isFuture()
                && $accountRecoveryRequest->contact_verification_expires_at?->isFuture() === true,
            409,
            'Ce lien de récupération est expiré ou a déjà été utilisé.',
        );

        return response()->json([
            'message' => 'Confirmez la récupération pour remplacer l’adresse et réinitialiser les accès existants.',
            'confirmation_required' => true,
        ]);
    }

    public function confirmContact(
        Request $request,
        RecoveryRequest $accountRecoveryRequest,
        CompleteAccountRecoveryAction $completeRecovery,
    ): JsonResponse {
        abort_unless($request->hasValidSignature(), 403, 'Lien de vérification invalide ou expiré.');

        $user = $completeRecovery->handle($accountRecoveryRequest);

        Password::broker()->deleteToken($user);
        Password::sendResetLink(['email' => $user->email]);

        return response()->json([
            'message' => 'Adresse vérifiée. Un lien de définition d’un nouveau mot de passe a été envoyé à cette adresse.',
        ]);
    }
}
