<?php

namespace App\Http\Controllers;

use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Turning authenticator-app two-factor authentication on and off. Optional
 * for everyone, and required before staff can use the moderation tools.
 */
class TwoFactorController extends Controller
{
    public function __construct(private TwoFactorService $twoFactor) {}

    /**
     * Start setting up: a new secret, as text and a QR code to scan.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', 'current_password:web']]);

        if ($request->user()->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['password' => 'Two-factor authentication is already on.']);
        }

        $this->twoFactor->begin($request->user());

        return response()->json(['data' => $this->twoFactor->setupDetails($request->user())]);
    }

    /**
     * Finish setting up with a code from the app. Returns the recovery codes, shown only this once.
     */
    public function confirm(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        $codes = $this->twoFactor->confirm($request->user(), $request->string('code')->toString());

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'That code is not valid. Check the time on your phone and try again.']);
        }

        return response()->json(['data' => ['recovery_codes' => $codes]]);
    }

    /**
     * Turn it off, with the password and a current code (or a recovery code).
     */
    public function destroy(Request $request): Response
    {
        $request->validate([
            'password' => ['required', 'string', 'current_password:web'],
            'code' => ['required', 'string', 'max:20'],
        ]);

        if (! $this->twoFactor->verify($request->user(), $request->string('code')->toString())) {
            throw ValidationException::withMessages(['code' => 'That code is not valid.']);
        }

        $this->twoFactor->disable($request->user());

        return response()->noContent();
    }

    /**
     * Replace the recovery codes, e.g. after using some.
     */
    public function recoveryCodes(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', 'current_password:web']]);

        if (! $request->user()->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['password' => 'Two-factor authentication is off.']);
        }

        return response()->json(['data' => ['recovery_codes' => $this->twoFactor->regenerateRecoveryCodes($request->user())]]);
    }
}
