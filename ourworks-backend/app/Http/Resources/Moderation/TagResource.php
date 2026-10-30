<?php

namespace App\Http\Resources\Moderation;

use App\Http\Resources\TagResource as PublicTagResource;
use App\Models\Tag;
use Illuminate\Http\Request;

/**
 * A tag with the details moderators manage: overrides and synonyms.
 *
 * @mixin Tag
 */
class TagResource extends PublicTagResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'official_override' => $this->official_override,
            'canonical' => $this->canonical ? ['id' => $this->canonical->id, 'name' => $this->canonical->name] : null,
            'synonyms' => $this->whenLoaded('synonyms', fn () => $this->synonyms->map(fn (Tag $synonym): array => [
                'id' => $synonym->id,
                'name' => $synonym->name,
            ])),
            'created_at' => $this->created_at,
        ];
    }
}
