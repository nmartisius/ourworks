<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Change the password. Other sessions are signed out on their next request
     * because their stored password hash no longer matches; this one is kept.
     */
    public function update(Request $request): Response
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        $user = $request->user();
        $user->password = $validated['password'];
        $user->rotateRememberToken();
        $user->save();

        return response()->noContent();
    }
}
