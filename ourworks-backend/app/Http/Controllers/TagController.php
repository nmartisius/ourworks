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
     * Suggest official tags in a category that match what was typed: names
     * starting with it first, then names containing it anywhere, then names
     * with a word that starts within a few typos of it; most used first
     * within each.
     */
    public function suggestions(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'category' => ['required', Rule::enum(TagCategory::class)],
            'q' => ['required', 'string', 'max:'.Tag::NAME_MAX],
        ]);

        $typed = mb_strtolower(Tag::normalizeName($validated['q']));
        $typos = self::typosAllowed($typed);

        // The fewest edits between what was typed and the text at the start of
        // any word in the name, give or take as many letters as typos allowed.
        $distance = <<<'SQL'
            (SELECT min(levenshtein(substr(name_normalized, start, char_length(?) + extra), ?))
            FROM generate_series(1, char_length(name_normalized)) AS start, generate_series(-?::int, ?::int) AS extra
            WHERE start = 1 OR substr(name_normalized, start - 1, 1) !~ '[[:alnum:]]')
            SQL;

        $ranked = Tag::query()
            ->official()
            ->where('category', $validated['category'])
            ->select('tags.*')
            ->selectRaw(
                "CASE WHEN strpos(name_normalized, ?) = 1 THEN 0
                    WHEN strpos(name_normalized, ?) > 0 THEN 1
                    WHEN ? > 0 AND {$distance} <= ? THEN 2
                END AS match_rank",
                [$typed, $typed, $typos, $typed, $typed, $typos, $typos, $typos],
            );

        $tags = Tag::query()
            ->fromSub($ranked, 'tags')
            ->whereNotNull('match_rank')
            ->orderBy('match_rank')
            ->orderByDesc('work_count')
            ->orderBy('name_normalized')
            ->limit(10)
            ->get();

        return TagResource::collection($tags);
    }

    /**
     * How many letters a suggestion may differ by: none for a few letters,
     * which would otherwise match nearly anything, and up to two for longer
     * text.
     */
    private static function typosAllowed(string $typed): int
    {
        return match (true) {
            mb_strlen($typed) <= 3 => 0,
            mb_strlen($typed) <= 5 => 1,
            default => 2,
        };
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
