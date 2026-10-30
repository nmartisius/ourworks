<?php

namespace App\Http\Resources;

use App\Models\Pseudonym;
use App\Services\AvatarService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Deliberately omits user_id: a pseudonym must never reveal the account behind it.
 *
 * @mixin Pseudonym
 */
class PseudonymResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'avatar_url' => app(AvatarService::class)->url($this->avatar_path),
            'renamable_at' => $this->renamableAt(),
            // Drafts included; tells the frontend whether deleting needs a choice about the works.
            'work_count' => $this->whenCounted('works'),
            'created_at' => $this->created_at,
        ];
    }
}
