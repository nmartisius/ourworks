<?php

namespace App\Http\Resources;

use App\Models\Appeal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An appeal, for the person who made it and for moderators. Suspensions are
 * shown through the pseudonym they were applied through, never the account.
 *
 * @mixin Appeal
 */
class AppealResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'subject_type' => $this->subject_type,
            'work' => $this->when($this->isAboutWork(), fn (): ?array => $this->work ? [
                'id' => $this->work->id,
                'title' => $this->work->title,
                'pseudonym' => ['id' => $this->work->pseudonym->id, 'name' => $this->work->pseudonym->name],
                'hidden_at' => $this->work->hidden_at,
            ] : null),
            'pseudonym' => $this->when(! $this->isAboutWork(), fn (): ?array => $this->pseudonym
                ? ['id' => $this->pseudonym->id, 'name' => $this->pseudonym->name]
                : null),
            'decision_at' => $this->decision_at,
            'original_reason' => $this->original_reason,
            'message' => $this->message,
            'status' => $this->status,
            'decided_at' => $this->decided_at,
            'decision_note' => $this->decision_note,
            'created_at' => $this->created_at,
            'can_decide' => $this->when($viewer->role->canModerate() && $viewer->id !== $this->user_id, fn (): bool => $this->canBeDecidedBy($viewer)),
        ];
    }
}
