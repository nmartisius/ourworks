<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class TwoFactorChallengeController extends Controller
{
    /** Where a sign-in waiting for its two-factor code is remembered. */
    public const SESSION_KEY = 'two_factor_login';

    /** How long after the password the code may be given. */
    public const MINUTES = 5;

    /**
     * Finish signing in with an authenticator code or a recovery code.
     */
    public function store(Request $request, TwoFactorService $twoFactor): UserResource
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        $pending = $request->session()->get(self::SESSION_KEY);
        $user = $pending && $pending['expires_at'] > now()->getTimestamp() ? User::query()->find($pending['id']) : null;

        if ($user === null) {
            $request->session()->forget(self::SESSION_KEY);

            throw ValidationException::withMessages(['code' => 'Your sign-in has expired. Please sign in again.']);
        }

        if (! $twoFactor->verify($user, $request->string('code')->toString())) {
            throw ValidationException::withMessages(['code' => 'That code is not valid.']);
        }

        $request->session()->forget(self::SESSION_KEY);
        Auth::guard('web')->login($user, $pending['remember']);
        $request->session()->regenerate();

        return UserResource::make($user->load('pseudonyms'));
    }
}
