<?php

namespace App\Http\Controllers;

use App\Models\Chapter;
use App\Models\Pseudonym;
use App\Models\Report;
use App\Models\Work;
use App\ReportReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    private const SUBJECTS = ['work' => Work::class, 'chapter' => Chapter::class, 'pseudonym' => Pseudonym::class];

    /**
     * Report a work, chapter or pseudonym to the moderators. Only things the
     * reporter can see may be reported, and moderators never learn who reported.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject_type' => ['required', Rule::in(array_keys(self::SUBJECTS))],
            'subject_id' => ['required', 'integer'],
            'reason' => ['required', Rule::enum(ReportReason::class)],
            'details' => ['nullable', 'string', 'max:'.Report::DETAILS_MAX],
        ]);

        /** @var Model|null $subject */
        $subject = self::SUBJECTS[$validated['subject_type']]::query()->find($validated['subject_id']);

        // Pseudonyms are public; works and chapters must be ones the reporter can see.
        if ($subject === null || (! $subject instanceof Pseudonym && Gate::denies('view', $subject))) {
            abort(404);
        }

        $report = new Report;
        $report->reporter()->associate($request->user());
        $report->subject()->associate($subject);
        $report->reason = $validated['reason'];
        $report->details = $validated['details'] ?? null;

        try {
            // In its own transaction, so a duplicate rolls back cleanly even inside an outer one.
            DB::transaction(fn () => $report->save());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'subject_id' => 'You have already reported this. A moderator will look at it soon.',
            ]);
        }

        return response()->json(['data' => ['id' => $report->id, 'status' => $report->status]], 201);
    }
}
