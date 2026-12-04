<?php

namespace App\Http\Controllers\Api;

use App\Actions\CompleteApiTwoFactorChallengeAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [strtolower(trim($validated['email']))])
            ->first();

        if (
            ! $user
            || ! $user->is_active
            || ! $user->hasVerifiedEmail()
            || ! Hash::check($validated['password'], $user->password)
        ) {
            throw ValidationException::withMessages([
                'email' => ['Adresse e-mail ou mot de passe incorrect.'],
            ]);
        }

        if ($user->role->requiresTwoFactorAuthentication() && ! $user->hasEnabledTwoFactorAuthentication()) {
            $user->tokens()->delete();

            return response()->json([
                'message' => 'Configurez et confirmez la double authentification avant de vous connecter à l’API.',
                'code' => 'two_factor_setup_required',
                'setup_url' => route('security.edit'),
            ], 403);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $challengeToken = Str::random(64);

            Cache::put(CompleteApiTwoFactorChallengeAction::cacheKey($challengeToken), [
                'user_id' => $user->id,
                'expires_at' => now()->addMinutes(5)->getTimestamp(),
                'attempts' => 0,
            ], now()->addMinutes(5));

            return response()->json([
                'two_factor_required' => true,
                'challenge_token' => $challengeToken,
                'expires_in' => 300,
            ], 202);
        }

        $user->tokens()->where('name', 'sgsis-api')->delete();
        $token = $user->createToken('sgsis-api')->plainTextToken;

        return response()->json([
            'message' => 'Connexion reussie.',
            'user' => $this->userPayload($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ]);
    }

    public function completeTwoFactorChallenge(
        Request $request,
        CompleteApiTwoFactorChallengeAction $completeChallenge,
    ): JsonResponse {
        $validated = $request->validate([
            'challenge_token' => ['required', 'string', 'size:64'],
            'code' => ['sometimes', 'required', 'string', 'regex:/^\\d{6}$/'],
            'recovery_code' => ['sometimes', 'required', 'string', 'max:255'],
        ]);

        $hasCode = array_key_exists('code', $validated);
        $hasRecoveryCode = array_key_exists('recovery_code', $validated);

        if ($hasCode === $hasRecoveryCode) {
            throw ValidationException::withMessages([
                'code' => ['Saisissez un seul code : code d’authentification ou code de récupération.'],
                'recovery_code' => ['Saisissez un seul code : code d’authentification ou code de récupération.'],
            ]);
        }

        $user = $completeChallenge->handle(
            $validated['challenge_token'],
            $validated['code'] ?? null,
            $validated['recovery_code'] ?? null,
        );

        $user->tokens()->where('name', 'sgsis-api')->delete();
        $token = $user->createToken('sgsis-api')->plainTextToken;

        return response()->json([
            'message' => 'Connexion reussie.',
            'user' => $this->userPayload($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Deconnexion reussie.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return response()->json([
            'user' => $this->userPayload($user),
        ]);
    }

    /**
     * @return array{id: int, name: string, email: string, role: string, organizational_function: string|null, is_active: bool}
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'organizational_function' => $user->organizational_function?->value,
            'is_active' => $user->is_active,
        ];
    }
}
