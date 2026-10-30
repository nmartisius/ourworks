<?php

namespace App\Http\Controllers;

use App\Http\Resources\TagResource;
use App\Models\Tag;
use App\TagCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class TagController extends Controller
{
    /**
     * The tag categories, in display order, with the rules a work's tags must
     * follow and the preset tags of the closed categories.
     */
    public function categories(): JsonResponse
    {
        $presets = Tag::query()
            ->whereIn('category', TagCategory::presetValues())
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Tag $tag): string => $tag->category->value);

        return response()->json(['data' => array_map(fn (TagCategory $category): array => [
            'category' => $category->value,
            'label' => $category->label(),
            'is_preset' => $category->isPreset(),
            'min_per_work' => $category->minPerWork(),
            'max_per_work' => $category->maxPerWork(),
            'presets' => $category->isPreset() ? TagResource::collection($presets->get($category->value, collect())) : null,
        ], TagCategory::cases())]);
    }

    /**
     * Suggest official tags in a category that start with what was typed,
     * most used first.
     */
    public function suggestions(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'category' => ['required', Rule::enum(TagCategory::class)],
            'q' => ['required', 'string', 'max:'.Tag::NAME_MAX],
        ]);

        $prefix = addcslashes(Tag::normalizeName($validated['q']), '\\%_');

        $tags = Tag::query()
            ->official()
            ->where('category', $validated['category'])
            ->whereRaw("name_normalized LIKE lower(?) || '%'", [$prefix])
            ->orderByDesc('work_count')
            ->orderBy('name_normalized')
            ->limit(10)
            ->get();

        return TagResource::collection($tags);
    }

    /**
     * Find a tag by its exact name (ignoring case and extra spaces), official
     * or not, e.g. to filter works by a tag that isn't suggested. A synonym
     * answers with the tag it was merged into.
     */
    public function lookup(Request $request): TagResource
    {
        $validated = $request->validate([
            'category' => ['required', Rule::enum(TagCategory::class)],
            'name' => ['required', 'string', 'max:'.Tag::NAME_MAX],
        ]);

        $tag = Tag::query()
            ->where('category', $validated['category'])
            ->whereRaw('name_normalized = lower(?)', [Tag::normalizeName($validated['name'])])
            ->firstOrFail();

        return TagResource::make($tag->canonical ?? $tag);
    }

    /**
     * Show one tag, e.g. for a tag's page listing its works.
     */
    public function show(Tag $tag): TagResource
    {
        return TagResource::make($tag);
    }
}
