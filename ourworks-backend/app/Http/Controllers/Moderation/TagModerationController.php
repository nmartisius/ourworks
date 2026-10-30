<?php

namespace App\Http\Controllers\Moderation;

use App\Http\Controllers\Controller;
use App\Http\Resources\Moderation\TagResource;
use App\Models\ModerationAction;
use App\Models\Tag;
use App\TagCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TagModerationController extends Controller
{
    /**
     * Every tag, official or not, synonyms included, most used first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:'.Tag::NAME_MAX],
            'category' => ['nullable', Rule::enum(TagCategory::class)],
            'filter' => ['nullable', Rule::in(['official', 'unofficial', 'synonyms'])],
        ]);

        $tags = Tag::query()
            ->with(['canonical', 'synonyms'])
            ->when($validated['q'] ?? null, fn (Builder $query, string $q) => $query
                ->whereRaw("name_normalized LIKE '%' || lower(?) || '%'", [addcslashes(Tag::normalizeName($q), '\\%_')]))
            ->when($validated['category'] ?? null, fn (Builder $query, string $category) => $query->where('category', $category))
            ->when(($validated['filter'] ?? null) === 'official', fn (Builder $query) => $query->official())
            ->when(($validated['filter'] ?? null) === 'unofficial', fn (Builder $query) => $query
                ->whereNull('canonical_id')
                ->whereNotIn('id', Tag::query()->official()->select('id')))
            ->when(($validated['filter'] ?? null) === 'synonyms', fn (Builder $query) => $query->whereNotNull('canonical_id'))
            ->orderByDesc('work_count')
            ->orderBy('name_normalized')
            ->paginate(30)
            ->withQueryString();

        return TagResource::collection($tags);
    }

    /**
     * Rename a tag (e.g. to fix its spelling), or set whether it is official
     * regardless of how many works use it (null returns to the usual rule).
     * Preset tags can't be changed here.
     */
    public function update(Request $request, Tag $tag): TagResource
    {
        if ($tag->category->isPreset() || $tag->isSynonym()) {
            abort(422, 'Preset tags and synonyms can\'t be changed.');
        }

        if (is_string($request->input('name'))) {
            $request->merge(['name' => Tag::normalizeName($request->input('name'))]);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:1', 'max:'.Tag::NAME_MAX, 'not_regex:/[,\p{Cc}]/u'],
            'official_override' => ['sometimes', 'nullable', 'boolean'],
        ], ['name.not_regex' => 'Tags cannot contain commas.']);

        try {
            DB::transaction(function () use ($request, $tag, $validated): void {
                if (array_key_exists('name', $validated) && $validated['name'] !== $tag->name) {
                    $from = $tag->name;
                    $tag->name = $validated['name'];
                    $tag->save();
                    ModerationAction::record($request->user(), 'tag.renamed', $tag, null, ['from' => $from]);
                }

                if (array_key_exists('official_override', $validated) && $validated['official_override'] !== $tag->official_override) {
                    $tag->official_override = $validated['official_override'];
                    $tag->save();
                    ModerationAction::record($request->user(), 'tag.official_changed', $tag, null, ['official_override' => $tag->official_override]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'name' => 'A '.$tag->category->value.' tag with that name already exists. Merge the two instead.',
            ]);
        }

        return TagResource::make($tag->fresh(['canonical', 'synonyms']));
    }

    /**
     * Merge a tag into another of the same category: its works move over, and
     * it stays behind as a synonym, so anyone using its name gets the other tag.
     */
    public function merge(Request $request, Tag $tag): TagResource
    {
        $validated = $request->validate([
            'into_id' => ['required', 'integer', Rule::exists('tags', 'id')->where('category', $tag->category->value)],
        ], ['into_id.exists' => 'Choose a tag in the same category.']);

        $into = Tag::query()->findOrFail($validated['into_id']);
        $into = $into->canonical ?? $into;

        if ($tag->category->isPreset() || $tag->isSynonym() || $into->is($tag)) {
            throw ValidationException::withMessages(['into_id' => 'This tag can\'t be merged into that one.']);
        }

        DB::transaction(function () use ($request, $tag, $into): void {
            DB::statement(
                'INSERT INTO tag_work (work_id, tag_id) SELECT work_id, ? FROM tag_work WHERE tag_id = ? ON CONFLICT DO NOTHING',
                [$into->id, $tag->id],
            );
            DB::table('tag_work')->where('tag_id', $tag->id)->delete();
            Tag::query()->where('canonical_id', $tag->id)->update(['canonical_id' => $into->id]);

            $tag->canonical()->associate($into);
            $tag->official_override = null;
            $tag->save();

            Tag::refreshWorkCounts([$tag->id, $into->id]);
            ModerationAction::record($request->user(), 'tag.merged', $tag, null, ['into' => $into->name, 'into_id' => $into->id]);
        });

        return TagResource::make($into->fresh(['canonical', 'synonyms']));
    }
}
