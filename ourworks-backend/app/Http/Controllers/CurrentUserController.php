<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use Illuminate\Http\Request;

class CurrentUserController extends Controller
{
    /**
     * Show the signed-in user's account.
     */
    public function show(Request $request): UserResource
    {
        return UserResource::make($request->user()->load(['pseudonyms' => fn ($query) => $query->withCount('works')]));
    }
}
