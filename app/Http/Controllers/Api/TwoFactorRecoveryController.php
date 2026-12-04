<?php

namespace App\Http\Controllers\Api;

use App\Actions\CompleteTwoFactorRecoveryAction;
use App\Actions\CreateTwoFactorRecoveryRequestAction;
use App\Actions\ReviewTwoFactorRecoveryRequestAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmTwoFactorRecoveryRequest as ConfirmRequest;
use App\Http\Requests\ReviewTwoFactorRecoveryRequest as ReviewRequest;
use App\Http\Requests\StoreTwoFactorRecoveryRequest as StoreRequest;
use App\Models\TwoFactorRecoveryRequest as RecoveryRequest;
use App\Models\User;
use App\TwoFactorRecoveryStatus;
use App\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TwoFactorRecoveryController extends Controller
{
    public function store(StoreRequest $request, CreateTwoFactorRecoveryRequestAction $create): JsonResponse
    {
        $validated = $request->validated();
        $create->handle(
            (string) $validated['account_email'],
            (string) $validated['reason'],
        );

        return response()->json([
            'message' => 'Si les informations correspondent à un compte pouvant être récupéré, la demande sera examinée par le Superadmin.',
        ], 202);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user() instanceof User && $request->user()->role === UserRole::Superadmin, 403);

        $validated = $request->validate([
            'status' => ['sometimes', 'string', 'in:pending_review,awaiting_confirmation,completed,rejected'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $requests = RecoveryRequest::query()
            ->with(['user:id,name,email', 'reviewer:id,name'])
            ->when(
                isset($validated['status']),
                fn ($query) => $query->where('status', $validated['status']),
            )
            ->latest('id')
            ->paginate($validated['per_page'] ?? 20);

        return response()->json($requests);
    }

    public function review(
        ReviewRequest $request,
        RecoveryRequest $twoFactorRecoveryRequest,
        ReviewTwoFactorRecoveryRequestAction $review,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $validated = $request->validated();
        $updatedRequest = $review->handle(
            $actor,
            $twoFactorRecoveryRequest,
            (string) $validated['decision'],
            isset($validated['review_comment']) ? (string) $validated['review_comment'] : null,
        );

        return response()->json([
            'message' => $updatedRequest->status === TwoFactorRecoveryStatus::AwaitingConfirmation
                ? 'Demande approuvée. Un lien de confirmation a été envoyé à l’adresse vérifiée du compte.'
                : 'Demande de récupération rejetée.',
            'data' => [
                'id' => $updatedRequest->getKey(),
                'status' => $updatedRequest->status->value,
                'reviewed_at' => $updatedRequest->reviewed_at,
            ],
        ]);
    }

    public function confirmPage(Request $request, RecoveryRequest $twoFactorRecoveryRequest): JsonResponse
    {
        abort_unless($request->hasValidSignature(), 403, 'Lien de confirmation invalide ou expiré.');
        abort_unless(
            $twoFactorRecoveryRequest->status === TwoFactorRecoveryStatus::AwaitingConfirmation
                && $twoFactorRecoveryRequest->expires_at->isFuture()
                && $twoFactorRecoveryRequest->confirmation_expires_at?->isFuture() === true,
            409,
            'Cette demande est expirée ou a déjà été utilisée.',
        );

        return response()->json([
            'message' => 'Confirmez la réinitialisation du second facteur avec le mot de passe actuel du compte.',
            'confirmation_required' => true,
        ]);
    }

    public function confirm(
        ConfirmRequest $request,
        RecoveryRequest $twoFactorRecoveryRequest,
        CompleteTwoFactorRecoveryAction $complete,
    ): JsonResponse {
        abort_unless($request->hasValidSignature(), 403, 'Lien de confirmation invalide ou expiré.');

        $complete->handle($twoFactorRecoveryRequest, (string) $request->validated('password'));

        return response()->json([
            'message' => 'Le second facteur a été réinitialisé. Reconnectez-vous et configurez immédiatement une nouvelle double authentification.',
        ]);
    }
}
