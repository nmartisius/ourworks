<?php

namespace App\Http\Resources\Moderation;

use App\Models\ModerationAction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A moderation log entry. Account emails (as the actor or the subject of a
 * role change) are shown to admins only; moderators see roles and IDs.
 *
 * @mixin ModerationAction
 */
class ModerationActionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isAdmin = $request->user()->role->isAdmin();

        return [
            'id' => $this->id,
            'action' => $this->action,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'subject_label' => $this->subject_type === 'user' && ! $isAdmin ? "Account #{$this->subject_id}" : $this->subject_label,
            'reason' => $this->reason,
            'details' => $this->details,
            'actor' => $this->actor ? [
                'id' => $this->actor->id,
                'role' => $this->actor->role,
                'email' => $this->when($isAdmin, $this->actor->email),
            ] : null,
            'created_at' => $this->created_at,
        ];
    }
}
