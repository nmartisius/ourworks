<?php

namespace App\Http\Resources\Moderation;

use App\Models\Chapter;
use App\Models\Pseudonym;
use App\Models\Report;
use App\Models\Work;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A report as moderators see it: never who made it.
 *
 * @mixin Report
 */
class ReportResource extends JsonResource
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
            'reason' => $this->reason,
            'reason_label' => $this->reason->label(),
            'details' => $this->details,
            'status' => $this->status,
            'subject_type' => $this->subject_type,
            'subject' => $this->subjectSummary(),
            'created_at' => $this->created_at,
            'resolved_at' => $this->resolved_at,
            'resolution_note' => $this->resolution_note,
        ];
    }

    /**
     * Enough about the reported thing to find and judge it, or null if it has since been deleted.
     *
     * @return array<string, mixed>|null
     */
    private function subjectSummary(): ?array
    {
        $subject = $this->subject;

        return match (true) {
            $subject instanceof Work => [
                'id' => $subject->id,
                'title' => $subject->title,
                'pseudonym' => ['id' => $subject->pseudonym->id, 'name' => $subject->pseudonym->name],
                'hidden_at' => $subject->hidden_at,
                'locked_at' => $subject->locked_at,
            ],
            $subject instanceof Chapter => [
                'id' => $subject->id,
                'title' => $subject->title,
                'position' => $subject->position,
                'work' => [
                    'id' => $subject->work->id,
                    'title' => $subject->work->title,
                    'pseudonym' => ['id' => $subject->work->pseudonym->id, 'name' => $subject->work->pseudonym->name],
                    'hidden_at' => $subject->work->hidden_at,
                    'locked_at' => $subject->work->locked_at,
                ],
            ],
            $subject instanceof Pseudonym => ['id' => $subject->id, 'name' => $subject->name],
            default => null,
        };
    }
}
