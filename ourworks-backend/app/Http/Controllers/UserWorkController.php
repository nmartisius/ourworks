<?php

namespace App\Http\Controllers;

use App\Http\Resources\WorkResource;
use App\Models\Work;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserWorkController extends Controller
{
    /**
     * List the signed-in user's works across all their pseudonyms, drafts
     * included, most recently edited first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $works = Work::query()
            ->whereRelation('pseudonym', 'user_id', $request->user()->id)
            ->with(['pseudonym', 'tags'])
            ->latest('updated_at')
            ->orderByDesc('id')
            ->paginate(20);

        return WorkResource::collection($works);
    }
}
