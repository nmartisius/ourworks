<?php

namespace App\Http\Resources;

use App\Models\Tag;
use App\Models\Work;
use App\Services\AvatarService;
use App\Services\CoverService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tags are sorted by category (rating, warnings, fandoms, ...), then name.
 * Counts cover published chapters only. The Markdown summary is included
 * for the author, who needs it to edit; readers get the rendered HTML.
 *
 * @mixin Work
 */
class WorkResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canEdit = $this->isOwnedBy($request->user());
        $canModerate = $this->isPublished() && (bool) $request->user()?->role->canModerate();

        return [
            'id' => $this->id,
            'title' => $this->title,
            // Only the public face of the pseudonym: never its owner, nor PseudonymResource's management fields.
            'pseudonym' => [
                'id' => $this->pseudonym->id,
                'name' => $this->pseudonym->name,
                'avatar_url' => app(AvatarService::class)->url($this->pseudonym->avatar_path),
            ],
            'summary_html' => $this->summary_html,
            'language' => $this->language,
            'cover_url' => app(CoverService::class)->url($this->cover_path),
            'tags' => TagResource::collection($this->whenLoaded('tags', fn () => $this->tags
                ->sortBy(fn (Tag $tag): string => $tag->category->sortOrder().':'.$tag->name_normalized)
                ->values())),
            'chapters' => ChapterResource::collection($this->whenLoaded('chapters')),
            'chapter_count' => $this->chapter_count,
            'expected_chapters' => $this->expected_chapters,
            'is_complete' => $this->isComplete(),
            'word_count' => $this->word_count,
            'published_at' => $this->published_at,
            'content_updated_at' => $this->content_updated_at,
            'can_edit' => $canEdit,
            'can_moderate' => $canModerate,
            // Why a moderator hid it, for the author and moderators only.
            $this->mergeWhen($canEdit || $canModerate, fn (): array => [
                'hidden_at' => $this->hidden_at,
                'hidden_reason' => $this->hidden_reason,
                'locked' => $this->isLocked(),
            ]),
            $this->mergeWhen($canEdit, fn (): array => [
                'summary' => $this->summary,
                'created_at' => $this->created_at,
                'updated_at' => $this->updated_at,
            ]),
        ];
    }
}
