<?php

namespace App\Http\Controllers\Moderation;

use App\AppealStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AppealResource;
use App\Models\Appeal;
use App\Models\ModerationAction;
use App\Models\User;
use App\Models\Work;
use App\Notifications\AppealDecided;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AppealController extends Controller
{
    /**
     * Appeals waiting for a decision, oldest first, or decided ones newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate(['status' => ['sometimes', Rule::enum(AppealStatus::class)]]);
        $status = AppealStatus::from($validated['status'] ?? AppealStatus::Open->value);

        $appeals = Appeal::query()
            ->where('status', $status)
            ->with(['work.pseudonym', 'pseudonym'])
            ->orderBy('created_at', $status === AppealStatus::Open ? 'asc' : 'desc')
            ->paginate(25)
            ->withQueryString();

        return AppealResource::collection($appeals);
    }

    /**
     * Grant an appeal (restore the work, or lift the suspension) or uphold
     * the decision. Either way the reason is sent to the person who appealed.
     */
    public function update(Request $request, Appeal $appeal): AppealResource
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in([AppealStatus::Granted->value, AppealStatus::Upheld->value])],
            'note' => ['required', 'string', 'max:2000'],
        ], ['note.required' => 'Explain the decision; it is sent to the person who appealed.']);

        $moderator = $request->user();

        if (! $appeal->canBeDecidedBy($moderator)) {
            abort(403, 'Another moderator must review an appeal against your own decision.');
        }

        DB::transaction(function () use ($appeal, $moderator, $validated): void {
            $appeal = Appeal::query()->whereKey($appeal->id)->lockForUpdate()->firstOrFail();

            if ($appeal->status !== AppealStatus::Open) {
                throw ValidationException::withMessages(['decision' => 'This appeal has already been decided.']);
            }

            $appeal->status = AppealStatus::from($validated['decision']);

            if ($appeal->status === AppealStatus::Granted) {
                $this->reverse($appeal, $moderator);
            }

            $appeal->decided_by = $moderator->id;
            $appeal->decided_at = now();
            $appeal->decision_note = $validated['note'];
            $appeal->save();

            ModerationAction::record($moderator, "appeal.{$appeal->status->value}", $appeal, $appeal->decision_note);
        });

        $appeal->refresh()->load(['user', 'work.pseudonym', 'pseudonym']);
        $appeal->user->notify(new AppealDecided($appeal));

        return AppealResource::make($appeal);
    }

    /**
     * Undo the appealed decision, if it is still the one in effect.
     */
    private function reverse(Appeal $appeal, User $moderator): void
    {
        if ($appeal->isAboutWork()) {
            $work = Work::query()->whereKey($appeal->subject_id)->lockForUpdate()->first();

            if ($work?->isLocked()) {
                throw ValidationException::withMessages(['decision' => 'This work has since been locked as evidence, so it can\'t be restored.']);
            }

            if ($work?->hidden_at?->equalTo($appeal->decision_at)) {
                $work->restore();
                ModerationAction::record($moderator, 'work.restored', $work, 'Appeal granted.');
            }

            return;
        }

        $account = User::query()->whereKey($appeal->subject_id)->lockForUpdate()->first();

        if ($account?->suspended_at?->equalTo($appeal->decision_at)) {
            $account->liftSuspension();

            if ($appeal->pseudonym) {
                ModerationAction::record($moderator, 'account.unsuspended', $appeal->pseudonym, 'Appeal granted.');
            }
        }
    }
}
