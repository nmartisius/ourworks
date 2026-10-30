<?php

namespace App\Http\Resources\Moderation;

use App\Models\Pseudonym;
use App\Services\AvatarService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A pseudonym as moderators see it. The account behind it stays hidden, and
 * a moderator only sees its suspension through the pseudonym it was applied
 * through, so pseudonyms can't be matched to each other. Admins see it from any.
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
        $account = $this->user;
        $showSuspension = $account->isSuspended()
            && ($request->user()->role->isAdmin() || $account->suspended_via_pseudonym_id === $this->id);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'avatar_url' => app(AvatarService::class)->url($this->avatar_path),
            'created_at' => $this->created_at,
            'suspension' => $showSuspension ? [
                'suspended_at' => $account->suspended_at,
                'until' => $account->suspended_until,
                'reason' => $account->suspension_reason,
            ] : null,
        ];
    }
}
