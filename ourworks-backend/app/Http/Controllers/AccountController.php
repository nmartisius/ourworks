<?php

namespace App\Http\Controllers;

use App\Services\AccountDeletionService;
use App\WorkDisposition;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    /**
     * Delete the signed-in user's account.
     *
     * Requires the current password, and an explicit choice of what happens to
     * the user's works: there is deliberately no default, so the frontend must ask.
     */
    public function destroy(Request $request, AccountDeletionService $deletion): Response
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'current_password:web'],
            'works' => ['required', Rule::enum(WorkDisposition::class)],
        ], [
            'works.required' => 'Choose whether to orphan or delete your works.',
        ]);

        abort_if($request->user()->isOrphanAccount(), 403);

        $deletion->delete($request->user(), WorkDisposition::from($validated['works']));

        // Not logout(): it would save a new remember token on the deleted user, re-inserting the row.
        Auth::guard('web')->logoutCurrentDevice();
        Auth::forgetUser(); // Sanctum's guard caches the user separately.

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }
}
