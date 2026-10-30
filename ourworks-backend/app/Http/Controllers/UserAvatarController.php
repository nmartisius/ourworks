<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Services\AvatarService;
use Illuminate\Http\Request;

class UserAvatarController extends Controller
{
    public function __construct(private AvatarService $avatars) {}

    /**
     * Upload or replace the account's profile picture.
     */
    public function store(Request $request): UserResource
    {
        $request->validate(['avatar' => AvatarService::rules()]);

        $user = $request->user();
        $previousPath = $user->avatar_path;

        $user->avatar_path = $this->avatars->store($request->file('avatar'));
        $user->save();

        $this->avatars->delete($previousPath);

        return UserResource::make($user->load('pseudonyms'));
    }

    /**
     * Remove the account's profile picture.
     */
    public function destroy(Request $request): UserResource
    {
        $user = $request->user();

        $this->avatars->delete($user->avatar_path);
        $user->avatar_path = null;
        $user->save();

        return UserResource::make($user->load('pseudonyms'));
    }
}
