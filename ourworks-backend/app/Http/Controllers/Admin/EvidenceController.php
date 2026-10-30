<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EvidenceRecord;
use App\Services\EvidenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Preserved evidence, for admins only: it holds emails and IP addresses.
 */
class EvidenceController extends Controller
{
    /**
     * Evidence records, active locks first, newest first.
     */
    public function index(): JsonResponse
    {
        $records = EvidenceRecord::query()
            ->with('locker')
            ->orderByRaw('released_at IS NOT NULL')
            ->latest('id')
            ->paginate(25);

        return response()->json([
            'data' => $records->getCollection()->map(fn (EvidenceRecord $record): array => [
                'id' => $record->id,
                'work_id' => $record->work_id,
                'work_title' => $record->content['work']['title'] ?? null,
                'pseudonym' => $record->author['pseudonym']['name'] ?? null,
                'account_email' => $record->author['account']['email'] ?? null,
                'reason' => $record->reason,
                'locked_by' => $record->locker?->email,
                'created_at' => $record->created_at,
                'released_at' => $record->released_at,
            ]),
            'meta' => ['current_page' => $records->currentPage(), 'last_page' => $records->lastPage(), 'total' => $records->total()],
        ]);
    }

    /**
     * Everything preserved, e.g. to download and hand to the authorities.
     */
    public function show(EvidenceRecord $record): JsonResponse
    {
        $record->load(['locker', 'releaser']);

        return response()->json(['data' => [
            'id' => $record->id,
            'work_id' => $record->work_id,
            'report_id' => $record->report_id,
            'reason' => $record->reason,
            'locked_by' => $record->locker?->email,
            'locked_at' => $record->created_at,
            'released_at' => $record->released_at,
            'released_by' => $record->releaser?->email,
            'release_note' => $record->release_note,
            'author' => $record->author,
            'content' => $record->content,
        ]]);
    }

    /**
     * Release the lock. The work stays hidden, and the record is kept.
     */
    public function destroy(Request $request, EvidenceRecord $record, EvidenceService $evidence): JsonResponse
    {
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        $evidence->release($record, $request->user(), $validated['note'] ?? null);

        return $this->show($record->refresh());
    }
}
