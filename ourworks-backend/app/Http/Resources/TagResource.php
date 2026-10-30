<?php

namespace App\Http\Resources;

use App\Models\Tag;
use App\TagCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Tag
 */
class TagResource extends JsonResource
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
            'category' => $this->category,
            'name' => $this->name,
            'is_official' => $this->isOfficial(),
            'work_count' => $this->work_count,
            'is_adult' => $this->when($this->category === TagCategory::Rating, fn (): bool => $this->adult),
        ];
    }
}
