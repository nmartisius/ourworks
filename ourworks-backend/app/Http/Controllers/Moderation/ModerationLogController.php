<?php

namespace App\Http\Controllers\Moderation;

use App\Http\Controllers\Controller;
use App\Http\Resources\Moderation\ModerationActionResource;
use App\Models\ModerationAction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ModerationLogController extends Controller
{
    /**
     * Everything moderators and admins have done, newest first, optionally
     * about one subject (e.g. ?subject_type=work&subject_id=3).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'subject_type' => ['sometimes', 'string', 'max:20'],
            'subject_id' => ['sometimes', 'integer'],
        ]);

        $actions = ModerationAction::query()
            ->with('actor')
            ->when($validated['subject_type'] ?? null, fn ($query, string $type) => $query->where('subject_type', $type))
            ->when($validated['subject_id'] ?? null, fn ($query, int $id) => $query->where('subject_id', $id))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return ModerationActionResource::collection($actions);
    }
}
