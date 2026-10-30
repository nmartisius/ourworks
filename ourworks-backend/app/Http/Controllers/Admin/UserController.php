<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ModerationAction;
use App\Models\User;
use App\Services\TwoFactorService;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Account management for admins, who alone may see emails and which
 * pseudonyms share an account.
 */
class UserController extends Controller
{
    /**
     * Find accounts by email, or list staff with ?role=moderator / ?role=admin.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:254'],
            'role' => ['nullable', Rule::enum(UserRole::class)],
        ]);

        $users = User::query()
            ->where('email', '!=', User::ORPHAN_ACCOUNT_EMAIL)
            ->when($validated['q'] ?? null, fn (Builder $query, string $q) => $query
                ->whereRaw("email LIKE '%' || lower(?) || '%'", [addcslashes($q, '\\%_')]))
            ->when($validated['role'] ?? null, fn (Builder $query, string $role) => $query->where('role', $role))
            ->with('pseudonyms')
            ->orderBy('email')
            ->paginate(25)
            ->withQueryString();

        return response()->json([
            'data' => $users->getCollection()->map($this->present(...)),
            'meta' => ['current_page' => $users->currentPage(), 'last_page' => $users->lastPage(), 'total' => $users->total()],
        ]);
    }

    /**
     * Change an account's role. Admins can't change their own role, and the
     * last admin can't be demoted.
     */
    public function updateRole(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['required', Rule::enum(UserRole::class)],
        ]);
        $role = UserRole::from($validated['role']);

        if ($user->is($request->user())) {
            abort(403, 'You can\'t change your own role.');
        }

        if ($user->isOrphanAccount()) {
            abort(403, 'The orphan account\'s role can\'t be changed.');
        }

        DB::transaction(function () use ($request, $user, $role): void {
            // Serialize role changes, so two admins can't demote each other at once.
            User::query()->where('role', UserRole::Admin)->lockForUpdate()->get();
            $user->refresh();

            if ($user->role === UserRole::Admin && $role !== UserRole::Admin
                && User::query()->where('role', UserRole::Admin)->count() <= 1) {
                throw ValidationException::withMessages(['role' => 'There must always be at least one admin.']);
            }

            if ($user->role === $role) {
                return;
            }

            $from = $user->role;
            $user->role = $role;
            $user->save();

            ModerationAction::record($request->user(), 'account.role_changed', $user, null, ['from' => $from->value, 'to' => $role->value]);
        });

        return response()->json(['data' => $this->present($user->load('pseudonyms'))]);
    }

    /**
     * Turn off someone's two-factor authentication, e.g. after they lost their
     * phone and recovery codes. They can sign in with their password again.
     */
    public function resetTwoFactor(Request $request, User $user, TwoFactorService $twoFactor): JsonResponse
    {
        if ($user->is($request->user())) {
            abort(403, 'Turn your own two-factor authentication off from your account page.');
        }

        $twoFactor->disable($user);
        ModerationAction::record($request->user(), 'account.two_factor_reset', $user);

        return response()->json(['data' => $this->present($user->load('pseudonyms'))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'email' => $user->email,
            'email_verified' => $user->hasVerifiedEmail(),
            'role' => $user->role,
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'suspension' => $user->isSuspended() ? [
                'until' => $user->suspended_until,
                'reason' => $user->suspension_reason,
                'via_pseudonym_id' => $user->suspended_via_pseudonym_id,
            ] : null,
            'pseudonyms' => $user->pseudonyms->map(fn ($pseudonym): array => ['id' => $pseudonym->id, 'name' => $pseudonym->name]),
            'created_at' => $user->created_at,
        ];
    }
}
