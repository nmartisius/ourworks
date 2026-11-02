<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Theme;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PreferencesController extends Controller
{
    /**
     * Change how the site looks for this account. Allowed while suspended,
     * since it only affects what the account itself sees.
     */
    public function update(Request $request): UserResource
    {
        $validated = $request->validate([
            'theme' => ['present', 'nullable', Rule::enum(Theme::class)],
        ]);

        $user = $request->user();
        $user->theme = $validated['theme'];
        $user->save();

        return UserResource::make($user->load(['pseudonyms' => fn ($query) => $query->withCount('works')]));
    }
}
