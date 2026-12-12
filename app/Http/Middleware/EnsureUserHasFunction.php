<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasFunction
{
    /**
     * Restrict a route to the listed organizational functions.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$functions): Response
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User && in_array($user->getRawOriginal('organizational_function'), $functions, true),
            403,
        );

        return $next($request);
    }
}
