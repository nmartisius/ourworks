<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePseudonymRequest;
use App\Http\Requests\UpdatePseudonymRequest;
use App\Http\Resources\PseudonymResource;
use App\Models\Pseudonym;
use App\Models\User;
use App\Services\AvatarService;
use App\Services\WorkDisposalService;
use App\WorkDisposition;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PseudonymController extends Controller
{
    /**
     * List the signed-in user's pseudonyms.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return PseudonymResource::collection($request->user()->pseudonyms()->withCount('works')->oldest('id')->get());
    }

    /**
     * Add a pseudonym, up to the per-user limit.
     */
    public function store(StorePseudonymRequest $request): JsonResponse
    {
        try {
            $pseudonym = DB::transaction(function () use ($request): Pseudonym {
                $user = $this->lockUser($request->user());

                if ($user->pseudonyms()->count() >= Pseudonym::MAX_PER_USER) {
                    throw ValidationException::withMessages([
                        'name' => 'You can have at most '.Pseudonym::MAX_PER_USER.' pseudonyms.',
                    ]);
                }

                return $user->pseudonyms()->create($request->validated());
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->nameTakenException();
        }

        return PseudonymResource::make($pseudonym)->response()->setStatusCode(201);
    }

    /**
     * Rename a pseudonym. The old name stays held for its owner for 30 days,
     * and look-alike renames (case or separators only) skip the cooldown.
     */
    public function update(UpdatePseudonymRequest $request, Pseudonym $pseudonym): PseudonymResource
    {
        try {
            $pseudonym = DB::transaction(function () use ($request, $pseudonym): Pseudonym {
                $pseudonym = Pseudonym::query()->whereKey($pseudonym->getKey())->lockForUpdate()->firstOrFail();
                $name = $request->validated('name');

                if (Pseudonym::skeletonsOf($name)[0] !== $pseudonym->name_skeleton) {
                    if ($renamableAt = $pseudonym->renamableAt()) {
                        throw ValidationException::withMessages([
                            'name' => 'You can rename this pseudonym again after '.$renamableAt->toDayDateTimeString().' UTC.',
                        ]);
                    }

                    $pseudonym->releaseName(holderId: $pseudonym->user_id);
                    $pseudonym->renamed_at = now();
                }

                $pseudonym->name = $name;
                $pseudonym->save();

                return $pseudonym;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->nameTakenException();
        }

        return PseudonymResource::make($pseudonym);
    }

    /**
     * Delete a pseudonym, holding its name for the owner for 30 days.
     * Every account keeps at least one pseudonym.
     *
     * If the pseudonym has works, the request must say whether to orphan or
     * delete them, as with account deletion: there is deliberately no default.
     */
    public function destroy(
        Request $request,
        Pseudonym $pseudonym,
        AvatarService $avatars,
        WorkDisposalService $works,
    ): Response {
        Gate::authorize('delete', $pseudonym);

        $validated = $request->validate([
            'works' => ['sometimes', Rule::enum(WorkDisposition::class)],
        ]);

        $workFiles = DB::transaction(function () use ($request, $pseudonym, $works, $validated): array {
            $user = $this->lockUser($request->user());

            if ($user->pseudonyms()->count() <= 1) {
                throw ValidationException::withMessages([
                    'pseudonym' => 'You must keep at least one pseudonym.',
                ]);
            }

            $workFiles = ['covers' => [], 'images' => []];

            if ($pseudonym->works()->exists()) {
                if (! isset($validated['works'])) {
                    throw ValidationException::withMessages([
                        'works' => 'This pseudonym has works. Choose whether to orphan or delete them.',
                    ]);
                }

                $workFiles = $works->dispose([$pseudonym->id], WorkDisposition::from($validated['works']));
            }

            $pseudonym->releaseName(holderId: $user->id);
            $pseudonym->delete();

            return $workFiles;
        });

        $avatars->delete($pseudonym->avatar_path);
        $works->deleteFiles($workFiles);

        return response()->noContent();
    }

    /**
     * Lock the user's row so concurrent pseudonym changes are applied one at a time.
     */
    private function lockUser(User $user): User
    {
        return User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
    }

    private function nameTakenException(): ValidationException
    {
        return ValidationException::withMessages(['name' => 'This name is taken or too similar to an existing name.']);
    }
}
