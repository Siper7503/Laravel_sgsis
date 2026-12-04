<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class EnsurePrivilegedUserHasTwoFactorEnabled
{
    /**
     * Require privileged accounts to configure and confirm two-factor authentication.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->role->requiresTwoFactorAuthentication()) {
            return $next($request);
        }

        if ($request->routeIs('two-factor.disable')) {
            throw ValidationException::withMessages([
                'two_factor' => ['La double authentification est obligatoire pour les comptes Admin et Superadmin.'],
            ]);
        }

        if ($user->hasEnabledTwoFactorAuthentication() || $this->isTwoFactorSetupRoute($request)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            $user->tokens()->delete();

            return response()->json([
                'message' => 'Configurez et confirmez la double authentification avant d’utiliser cette fonctionnalité.',
                'code' => 'two_factor_setup_required',
                'setup_url' => route('security.edit'),
            ], Response::HTTP_FORBIDDEN);
        }

        return redirect()
            ->route('security.edit')
            ->with('status', 'Configurez et confirmez la double authentification pour accéder au système.');
    }

    private function isTwoFactorSetupRoute(Request $request): bool
    {
        return $request->routeIs(
            'security.edit',
            'password.confirm',
            'password.confirm.store',
            'password.confirmation',
            'verification.notice',
            'verification.verify',
            'verification.send',
            'two-factor.enable',
            'two-factor.confirm',
            'two-factor.qr-code',
            'two-factor.secret-key',
            'two-factor.recovery-codes',
            'two-factor.regenerate-recovery-codes',
            'logout',
        );
    }
}
