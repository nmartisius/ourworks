<?php

namespace App\Http\Controllers\Moderation;

use App\Http\Controllers\Controller;
use App\Http\Resources\WorkResource;
use App\Models\Report;
use App\Models\Work;
use App\Services\EvidenceService;
use Illuminate\Http\Request;

class EvidenceLockController extends Controller
{
    /**
     * Lock a work as evidence of suspected illegal content: hide and freeze
     * it, and preserve who posted it. Optionally tied to the report that
     * prompted it. Only admins can see the preserved evidence.
     */
    public function store(Request $request, Work $work, EvidenceService $evidence): WorkResource
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'report_id' => ['nullable', 'integer', 'exists:reports,id'],
        ]);

        $evidence->lock(
            $work,
            $request->user(),
            $validated['reason'],
            isset($validated['report_id']) ? Report::query()->find($validated['report_id']) : null,
        );

        return WorkResource::make($work->fresh(['tags', 'pseudonym']));
    }
}
