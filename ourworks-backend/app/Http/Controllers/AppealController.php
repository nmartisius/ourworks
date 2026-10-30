<?php

namespace App\Http\Controllers;

use App\Http\Resources\AppealResource;
use App\Models\Appeal;
use App\Models\ModerationAction;
use App\Models\Work;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AppealController extends Controller
{
    /**
     * The signed-in user's appeals, newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $appeals = Appeal::query()
            ->where('user_id', $request->user()->id)
            ->with(['work.pseudonym', 'pseudonym'])
            ->latest('id')
            ->get();

        return AppealResource::collection($appeals);
    }

    /**
     * Appeal against one of your works being hidden, or your account being
     * suspended. Each decision can be appealed once. Works locked as
     * evidence of suspected illegal content can't be appealed here.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject_type' => ['required', Rule::in(['work', 'suspension'])],
            'work_id' => ['required_if:subject_type,work', 'integer'],
            'message' => ['required', 'string', 'max:'.Appeal::MESSAGE_MAX],
        ]);

        $user = $request->user();
        $appeal = new Appeal;
        $appeal->user()->associate($user);
        $appeal->subject_type = $validated['subject_type'];
        $appeal->message = $validated['message'];

        if ($appeal->isAboutWork()) {
            $work = Work::query()->find($validated['work_id']);

            if ($work === null || ! $work->isOwnedBy($user)) {
                abort(404);
            }

            if ($work->isLocked()) {
                throw ValidationException::withMessages(['work_id' => 'This work is under review and can\'t be appealed here. Contact us by email instead.']);
            }

            if (! $work->isHidden()) {
                throw ValidationException::withMessages(['work_id' => 'This work is not hidden.']);
            }

            $appeal->subject_id = $work->id;
            $appeal->decision_at = $work->hidden_at;
            $appeal->original_reason = $work->hidden_reason;
            $appeal->original_actor_id = $this->latestActor('work.hidden', 'work', $work->id);
        } else {
            if (! $user->isSuspended()) {
                throw ValidationException::withMessages(['subject_type' => 'Your account is not suspended.']);
            }

            $appeal->subject_id = $user->id;
            $appeal->pseudonym_id = $user->suspended_via_pseudonym_id;
            $appeal->decision_at = $user->suspended_at;
            $appeal->original_reason = $user->suspension_reason;
            $appeal->original_actor_id = $this->latestActor('account.suspended', 'pseudonym', $user->suspended_via_pseudonym_id);
        }

        try {
            DB::transaction(fn () => $appeal->save());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['message' => 'You have already appealed this decision.']);
        }

        return AppealResource::make($appeal->load(['work.pseudonym', 'pseudonym']))->response()->setStatusCode(201);
    }

    /**
     * Who made the decision being appealed, from the moderation log.
     */
    private function latestActor(string $action, string $subjectType, ?int $subjectId): ?int
    {
        return ModerationAction::query()
            ->where('action', $action)
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->latest('id')
            ->value('actor_id');
    }
}
