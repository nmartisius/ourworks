<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthenticatedSessionController extends Controller
{
    /**
     * Sign in, issuing a fresh session ID to prevent session fixation.
     *
     * Accounts with two-factor authentication aren't signed in yet: the
     * response says a code is needed, and TwoFactorChallengeController
     * finishes signing in once it's given.
     */
    public function store(LoginRequest $request): UserResource|JsonResponse
    {
        $user = $request->validatedUser();

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->regenerate();
            $request->session()->put(TwoFactorChallengeController::SESSION_KEY, [
                'id' => $user->id,
                'remember' => $request->boolean('remember'),
                'expires_at' => now()->addMinutes(TwoFactorChallengeController::MINUTES)->getTimestamp(),
            ]);

            return response()->json(['two_factor_required' => true]);
        }

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return UserResource::make($user->load('pseudonyms'));
    }

    /**
     * Sign out, destroying the session and rotating the CSRF token.
     */
    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();
        Auth::forgetUser(); // Sanctum's guard caches the user separately.

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }
}
