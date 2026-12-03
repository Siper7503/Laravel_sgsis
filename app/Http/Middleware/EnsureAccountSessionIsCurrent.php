<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountSessionIsCurrent
{
    /**
     * Reject browser sessions created before an account access change.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($request->hasSession() && $user instanceof User) {
            $sessionKey = 'account_session_version_'.$user->getKey();
            $sessionVersion = $request->session()->get($sessionKey);

            if ($sessionVersion !== null && (int) $sessionVersion !== $user->session_version) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                throw new AuthenticationException;
            }
        }

        $response = $next($request);
        $authenticatedUser = $request->user();

        if ($request->hasSession() && $authenticatedUser instanceof User) {
            $request->session()->put(
                'account_session_version_'.$authenticatedUser->getKey(),
                $authenticatedUser->session_version,
            );
        }

        return $response;
    }
}
