<?php

namespace App\Http\Controllers\Moderation;

use App\Http\Controllers\Controller;
use App\Http\Resources\Moderation\ReportResource;
use App\Models\Chapter;
use App\Models\ModerationAction;
use App\Models\Report;
use App\Models\Work;
use App\ReportStatus;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    /**
     * The report queue: open reports oldest first, or handled ones newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::enum(ReportStatus::class)],
        ]);
        $status = ReportStatus::from($validated['status'] ?? ReportStatus::Open->value);

        $reports = Report::query()
            ->where('status', $status)
            ->with(['subject' => fn (MorphTo $morph) => $morph->morphWith([
                Work::class => ['pseudonym'],
                Chapter::class => ['work.pseudonym'],
            ])])
            ->orderBy('created_at', $status === ReportStatus::Open ? 'asc' : 'desc')
            ->paginate(25)
            ->withQueryString();

        return ReportResource::collection($reports);
    }

    /**
     * Close a report as resolved (action taken) or dismissed (none needed).
     */
    public function update(Request $request, Report $report): ReportResource
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([ReportStatus::Resolved->value, ReportStatus::Dismissed->value])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $report, $validated): void {
            if ($report->status !== ReportStatus::Open) {
                throw ValidationException::withMessages(['status' => 'This report has already been handled.']);
            }

            $report->status = ReportStatus::from($validated['status']);
            $report->resolved_by = $request->user()->id;
            $report->resolved_at = now();
            $report->resolution_note = $validated['note'] ?? null;
            $report->save();

            ModerationAction::record($request->user(), "report.{$report->status->value}", $report, $report->resolution_note);
        });

        return ReportResource::make($report->load('subject'));
    }
}
