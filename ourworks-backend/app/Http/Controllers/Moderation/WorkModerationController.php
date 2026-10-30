<?php

namespace App\Http\Controllers\Moderation;

use App\Http\Controllers\Controller;
use App\Http\Resources\WorkResource;
use App\Models\ModerationAction;
use App\Models\Work;
use App\Notifications\WorkHidden;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkModerationController extends Controller
{
    /**
     * Hide a published work from everyone but its author and moderators, and
     * tell the author why.
     */
    public function store(Request $request, Work $work): WorkResource
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $work, $validated): void {
            if ($work->lockedForUpdate()->isHidden()) {
                throw ValidationException::withMessages(['reason' => 'This work is already hidden.']);
            }

            $work->hide($validated['reason']);
            ModerationAction::record($request->user(), 'work.hidden', $work, $validated['reason']);
        });

        $author = $work->pseudonym->user;

        if (! $author->isOrphanAccount()) {
            $author->notify(new WorkHidden($work));
        }

        return WorkResource::make($work->load(['tags', 'pseudonym']));
    }

    /**
     * Make a hidden work visible again.
     */
    public function destroy(Request $request, Work $work): WorkResource
    {
        DB::transaction(function () use ($request, $work): void {
            $current = $work->lockedForUpdate();

            if (! $current->isHidden()) {
                throw ValidationException::withMessages(['work' => 'This work is not hidden.']);
            }

            if ($current->isLocked()) {
                throw ValidationException::withMessages(['work' => 'This work is locked as evidence. An admin must release the lock first.']);
            }

            $work->restore();
            ModerationAction::record($request->user(), 'work.restored', $work);
        });

        return WorkResource::make($work->load(['tags', 'pseudonym']));
    }
}
