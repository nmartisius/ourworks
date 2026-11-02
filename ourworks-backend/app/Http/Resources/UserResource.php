<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Services\AvatarService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The authenticated user's own account. Never return this for another user.
 *
 * @mixin User
 */
class UserResource extends JsonResource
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
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            'avatar_url' => app(AvatarService::class)->url($this->avatar_path),
            'role' => $this->role,
            'adult_confirmed' => $this->adult_confirmed_at !== null,
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'pending_email' => $this->pending_email,
            'theme' => $this->theme,
            // The account's own suspension, so the frontend can explain why posting is blocked.
            'suspension' => $this->isSuspended() ? [
                'since' => $this->suspended_at,
                'until' => $this->suspended_until,
                'reason' => $this->suspension_reason,
            ] : null,
            'pseudonyms' => PseudonymResource::collection($this->whenLoaded('pseudonyms')),
            'created_at' => $this->created_at,
        ];
    }
}
