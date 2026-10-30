<?php

namespace App\Http\Controllers\Moderation;

use App\Http\Controllers\Controller;
use App\Http\Resources\Moderation\PseudonymResource;
use App\Models\ModerationAction;
use App\Models\Pseudonym;
use App\Models\User;
use App\Notifications\AccountSuspended;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moderators act on accounts only through a pseudonym, so they never learn
 * an account's email or which other pseudonyms belong to it.
 */
class SuspensionController extends Controller
{
    /**
     * Find pseudonyms by the start of their name.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate(['q' => ['required', 'string', 'max:30']]);

        $pseudonyms = Pseudonym::query()
            ->whereRaw("lower(name) LIKE lower(?) || '%'", [addcslashes($validated['q'], '\\%_')])
            ->with('user')
            ->orderBy('name')
            ->limit(25)
            ->get();

        return PseudonymResource::collection($pseudonyms);
    }

    public function show(Pseudonym $pseudonym): PseudonymResource
    {
        return PseudonymResource::make($pseudonym->load('user'));
    }

    /**
     * Suspend the account behind a pseudonym, replacing any current
     * suspension. Without "until" it lasts until lifted.
     */
    public function store(Request $request, Pseudonym $pseudonym): PseudonymResource
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'until' => ['nullable', 'date', 'after:now'],
        ]);

        $account = DB::transaction(function () use ($request, $pseudonym, $validated): User {
            $account = User::query()->whereKey($pseudonym->user_id)->lockForUpdate()->firstOrFail();
            $this->ensureCanActOn($request->user(), $account);

            $until = isset($validated['until']) ? Carbon::parse($validated['until']) : null;
            $account->suspend($pseudonym, $until, $validated['reason']);

            ModerationAction::record($request->user(), 'account.suspended', $pseudonym, $validated['reason'], [
                'until' => $until?->toIso8601String(),
            ]);

            return $account;
        });

        $account->notify(new AccountSuspended);

        return PseudonymResource::make($pseudonym->setRelation('user', $account));
    }

    /**
     * Lift the suspension. Moderators can only do so through the pseudonym it
     * was applied through; to them, the others don't look suspended at all.
     */
    public function destroy(Request $request, Pseudonym $pseudonym): PseudonymResource
    {
        $account = DB::transaction(function () use ($request, $pseudonym): User {
            $account = User::query()->whereKey($pseudonym->user_id)->lockForUpdate()->firstOrFail();
            $visible = $request->user()->role->isAdmin() || $account->suspended_via_pseudonym_id === $pseudonym->id;

            if (! $account->isSuspended() || ! $visible) {
                throw ValidationException::withMessages(['pseudonym' => 'This pseudonym\'s account is not suspended.']);
            }

            $this->ensureCanActOn($request->user(), $account);
            $account->liftSuspension();
            ModerationAction::record($request->user(), 'account.unsuspended', $pseudonym);

            return $account;
        });

        return PseudonymResource::make($pseudonym->setRelation('user', $account));
    }

    private function ensureCanActOn(User $actor, User $account): void
    {
        if ($account->is($actor)) {
            abort(403, 'You can\'t suspend your own account.');
        }

        if ($account->isOrphanAccount() || ! $actor->role->outranks($account->role)) {
            abort(403, 'You can\'t suspend this account.');
        }
    }
}
