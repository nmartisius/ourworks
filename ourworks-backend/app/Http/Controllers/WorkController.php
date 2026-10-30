<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWorkRequest;
use App\Http\Requests\UpdateWorkRequest;
use App\Http\Resources\WorkResource;
use App\Models\Chapter;
use App\Models\Work;
use App\Services\WorkDisposalService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WorkController extends Controller
{
    /**
     * List published works, most recently updated first. Optionally filtered
     * to one pseudonym, to works with all of "tags", and to works with none
     * of "exclude_tags" (e.g. to hide a warning). Guests don't see works with
     * an adult rating.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'pseudonym' => ['sometimes', 'integer'],
            'tags' => ['sometimes', 'list', 'max:10'],
            'tags.*' => ['integer'],
            'exclude_tags' => ['sometimes', 'list', 'max:20'],
            'exclude_tags.*' => ['integer'],
        ]);

        $works = Work::query()
            ->visible()
            ->when($request->user() === null, fn (Builder $query) => $query->withoutAdultContent())
            ->when($request->integer('pseudonym'), fn (Builder $query, int $id) => $query->where('pseudonym_id', $id))
            ->when($validated['tags'] ?? [], function (Builder $query, array $tagIds): void {
                foreach (array_unique($tagIds) as $tagId) {
                    $query->whereRelation('tags', 'tags.id', (int) $tagId);
                }
            })
            ->when($validated['exclude_tags'] ?? [], fn (Builder $query, array $tagIds) => $query
                ->whereDoesntHave('tags', fn (Builder $query) => $query->whereIn('tags.id', $tagIds)))
            ->with(['pseudonym', 'tags'])
            ->orderByDesc('content_updated_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return WorkResource::collection($works);
    }

    /**
     * Show a work with its table of contents. The author also sees drafts.
     */
    public function show(Request $request, Work $work): WorkResource
    {
        Gate::authorize('view', $work);

        $isAuthor = $work->isOwnedBy($request->user());

        $work->load(['tags', 'chapters' => fn (HasMany $query) => $query
            ->select(Chapter::SUMMARY_COLUMNS)
            ->unless($isAuthor, fn (Builder $query) => $query->published())
            ->orderBy('position'),
        ]);

        return WorkResource::make($work);
    }

    /**
     * Create a work as a draft, once the author has agreed to the current
     * content rules. It can be published once it has a published chapter.
     */
    public function store(StoreWorkRequest $request): JsonResponse
    {
        $work = DB::transaction(function () use ($request): Work {
            $work = new Work($request->safe()->except(['pseudonym_id', 'tags', 'content_rules_version']));
            $work->pseudonym_id = $request->validated('pseudonym_id');
            $work->content_rules_version = $request->validated('content_rules_version');
            $work->save();

            $work->syncTags($request->validated('tags', []));

            return $work;
        });

        return WorkResource::make($work->load(['pseudonym', 'tags', 'chapters']))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update a work's details, move it to another of the author's pseudonyms,
     * or publish or unpublish it.
     */
    public function update(UpdateWorkRequest $request, Work $work): WorkResource
    {
        $work = DB::transaction(function () use ($request, $work): Work {
            $work = $work->lockedForUpdate();
            $work->fill($request->safe()->except(['pseudonym_id', 'tags', 'published']));

            if ($request->has('pseudonym_id')) {
                $work->pseudonym_id = $request->validated('pseudonym_id');
            }

            if ($request->has('published')) {
                $this->setPublished($work, $request->boolean('published'));
            }

            $work->save();

            if ($request->has('tags')) {
                $work->syncTags($request->validated('tags'));
            }

            return $work;
        });

        return WorkResource::make($work->load(['pseudonym', 'tags', 'chapters' => fn (HasMany $query) => $query
            ->select(Chapter::SUMMARY_COLUMNS)
            ->orderBy('position'),
        ]));
    }

    /**
     * Permanently delete a work with its chapters, cover and images.
     */
    public function destroy(Work $work, WorkDisposalService $disposal): Response
    {
        Gate::authorize('delete', $work);

        $files = DB::transaction(fn (): array => $disposal->deleteWorks(Work::query()->whereKey($work->getKey())));
        $disposal->deleteFiles($files);

        return response()->noContent();
    }

    private function setPublished(Work $work, bool $published): void
    {
        if (! $published) {
            $work->published_at = null;

            return;
        }

        if ($work->isPublished()) {
            return;
        }

        if ($work->chapter_count === 0) {
            throw ValidationException::withMessages([
                'published' => 'Publish at least one chapter before publishing the work.',
            ]);
        }

        $work->published_at = now();
        $work->content_updated_at = now();
    }
}
