<?php

namespace App\Http\Resources;

use App\Models\Chapter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Chapter lists load Chapter::SUMMARY_COLUMNS only, so the text fields
 * appear only when the chapter was loaded in full. The Markdown sources are
 * included for the author alone, who needs them to edit.
 *
 * @mixin Chapter
 */
class ChapterResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hasContent = $this->resource->hasAttribute('body_html');

        return [
            'id' => $this->id,
            'position' => $this->position,
            'title' => $this->title,
            'word_count' => $this->word_count,
            'published_at' => $this->published_at,
            'updated_at' => $this->updated_at,
            $this->mergeWhen($hasContent, fn (): array => [
                'notes_html' => $this->notes_html,
                'body_html' => $this->body_html,
                'end_notes_html' => $this->end_notes_html,
            ]),
            $this->mergeWhen($hasContent && $this->work->isOwnedBy($request->user()), fn (): array => [
                'notes' => $this->notes,
                'body' => $this->body,
                'end_notes' => $this->end_notes,
            ]),
        ];
    }
}
