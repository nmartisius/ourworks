<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreChapterRequest;
use App\Http\Requests\UpdateChapterRequest;
use App\Http\Resources\ChapterResource;
use App\Models\Chapter;
use App\Models\Work;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ChapterController extends Controller
{
    /**
     * Show a chapter's text, with its number among the chapters the viewer
     * can see and the neighbouring chapters for navigation.
     */
    public function show(Request $request, Work $work, Chapter $chapter): ChapterResource
    {
        $chapter->setRelation('work', $work);
        Gate::authorize('view', $chapter);

        $chapterIds = $work->chapters()
            ->unless($work->isOwnedBy($request->user()), fn (Builder $query) => $query->published())
            ->orderBy('position')
            ->pluck('id')
            ->all();
        $index = array_search($chapter->id, $chapterIds, true);

        return ChapterResource::make($chapter)->additional(['navigation' => [
            'number' => $index + 1,
            'total' => count($chapterIds),
            'previous_id' => $chapterIds[$index - 1] ?? null,
            'next_id' => $chapterIds[$index + 1] ?? null,
        ]]);
    }

    /**
     * Add a chapter after the existing ones.
     */
    public function store(StoreChapterRequest $request, Work $work): JsonResponse
    {
        $chapter = DB::transaction(function () use ($request, $work): Chapter {
            $work = $work->lockedForUpdate();

            $chapter = new Chapter($request->safe()->except('published'));
            $chapter->work()->associate($work);
            $chapter->published_at = $request->boolean('published') ? now() : null;
            $chapter->save();

            return $chapter;
        });

        return ChapterResource::make($chapter)->response()->setStatusCode(201);
    }

    /**
     * Edit a chapter, or publish or unpublish it.
     */
    public function update(UpdateChapterRequest $request, Work $work, Chapter $chapter): ChapterResource
    {
        $chapter = DB::transaction(function () use ($request, $work, $chapter): Chapter {
            $work = $work->lockedForUpdate();
            $chapter = $work->chapters()->whereKey($chapter->getKey())->firstOrFail();
            $chapter->setRelation('work', $work);

            $chapter->fill($request->safe()->except('published'));

            if ($request->has('published')) {
                $published = $request->boolean('published');

                if ($published && ! $chapter->isPublished()) {
                    $chapter->published_at = now();
                } elseif (! $published && $chapter->isPublished()) {
                    $this->ensureWorkKeepsAPublishedChapter($work);
                    $chapter->published_at = null;
                }
            }

            $chapter->save();

            return $chapter;
        });

        return ChapterResource::make($chapter);
    }

    /**
     * Delete a chapter, moving the later chapters up.
     */
    public function destroy(Work $work, Chapter $chapter): Response
    {
        Gate::authorize('update', $work);

        DB::transaction(function () use ($work, $chapter): void {
            $work = $work->lockedForUpdate();
            $chapter = $work->chapters()->whereKey($chapter->getKey())->firstOrFail();
            $chapter->setRelation('work', $work);

            if ($chapter->isPublished()) {
                $this->ensureWorkKeepsAPublishedChapter($work);
            }

            $chapter->delete();
            $work->chapters()->where('position', '>', $chapter->position)->decrement('position');
        });

        return response()->noContent();
    }

    /**
     * Refuse to take away the last published chapter of a published work.
     */
    private function ensureWorkKeepsAPublishedChapter(Work $work): void
    {
        if ($work->isPublished() && $work->chapter_count <= 1) {
            throw ValidationException::withMessages([
                'chapter' => 'A published work needs at least one published chapter. Unpublish the work first.',
            ]);
        }
    }
}
