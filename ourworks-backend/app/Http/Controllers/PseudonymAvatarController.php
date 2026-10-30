<?php

namespace App\Http\Controllers;

use App\Http\Resources\PseudonymResource;
use App\Models\Pseudonym;
use App\Services\AvatarService;
use Illuminate\Http\Request;

class PseudonymAvatarController extends Controller
{
    public function __construct(private AvatarService $avatars) {}

    /**
     * Upload or replace a pseudonym's profile picture.
     */
    public function store(Request $request, Pseudonym $pseudonym): PseudonymResource
    {
        $request->validate(['avatar' => AvatarService::rules()]);

        $previousPath = $pseudonym->avatar_path;

        $pseudonym->avatar_path = $this->avatars->store($request->file('avatar'));
        $pseudonym->save();

        $this->avatars->delete($previousPath);

        return PseudonymResource::make($pseudonym);
    }

    /**
     * Remove a pseudonym's profile picture.
     */
    public function destroy(Pseudonym $pseudonym): PseudonymResource
    {
        $this->avatars->delete($pseudonym->avatar_path);
        $pseudonym->avatar_path = null;
        $pseudonym->save();

        return PseudonymResource::make($pseudonym);
    }
}
