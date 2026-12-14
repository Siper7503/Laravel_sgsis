<?php

namespace App\Http\Controllers\Auth;

use App\Actions\PrivilegedEmailTwoFactorChallengeAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Symfony\Component\HttpFoundation\Response;

class EmailTwoFactorChallengeController extends Controller
{
    public function send(Request $request, PrivilegedEmailTwoFactorChallengeAction $challenge): RedirectResponse
    {
        $user = $this->challengedUser($request);

        $challenge->sendCode($user, $this->challengeId($request, $user));

        return back();
    }

    public function verify(
        Request $request,
        PrivilegedEmailTwoFactorChallengeAction $challenge,
        StatefulGuard $guard,
        TwoFactorLoginResponse $loginResponse,
    ): Response {
        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);
        $user = $this->challengedUser($request);

        $challenge->verifyCode($user, $this->challengeId($request, $user), $validated['code']);

        $remember = (bool) $request->session()->pull('login.remember', false);
        $request->session()->forget([
            'login.id',
            'login.email_otp_challenge_id',
            'login.email_otp_user_id',
        ]);
        $guard->login($user, $remember);
        $request->session()->regenerate();

        return $loginResponse->toResponse($request);
    }

    private function challengedUser(Request $request): User
    {
        $userId = filter_var($request->session()->get('login.id'), FILTER_VALIDATE_INT);
        $user = $userId === false ? null : User::query()->find($userId);

        if (! $user instanceof User) {
            throw new HttpResponseException(redirect()->route('login'));
        }

        abort_unless($user->role->requiresTwoFactorAuthentication(), 404);

        if (! $user->is_active || ! $user->hasVerifiedEmail() || ! $user->hasEnabledTwoFactorAuthentication()) {
            throw new HttpResponseException(redirect()->route('login'));
        }

        return $user;
    }

    private function challengeId(Request $request, User $user): string
    {
        $challengeId = $request->session()->get('login.email_otp_challenge_id');
        $challengeUserId = filter_var(
            $request->session()->get('login.email_otp_user_id'),
            FILTER_VALIDATE_INT,
        );

        if (! is_string($challengeId) || $challengeUserId !== $user->id) {
            $challengeId = Str::random(64);
            $request->session()->put([
                'login.email_otp_challenge_id' => $challengeId,
                'login.email_otp_user_id' => $user->id,
            ]);
        }

        return $challengeId;
    }
}
