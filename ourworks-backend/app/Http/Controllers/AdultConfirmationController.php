<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use Illuminate\Http\Request;

class AdultConfirmationController extends Controller
{
    /**
     * Record that the signed-in user confirmed they are 18 or older, which
     * lets them open works with an adult rating. Asked once per account.
     */
    public function __invoke(Request $request): UserResource
    {
        $user = $request->user();
        $user->adult_confirmed_at ??= now();
        $user->save();

        return UserResource::make($user->load(['pseudonyms' => fn ($query) => $query->withCount('works')]));
    }
}
