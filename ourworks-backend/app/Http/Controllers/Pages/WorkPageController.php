<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Models\Work;
use App\Services\CoverService;
use App\Services\SpaShell;
use App\TagCategory;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class WorkPageController extends Controller
{
    /**
     * A work's page with its title, summary and tags already in the HTML, so
     * search engines and link previews can read them. Never the chapter text:
     * writers may not want it read by crawlers (see RobotsController).
     *
     * Rendered as a guest sees the work; the app shows the signed-in view.
     * Works a guest can't open get the plain app, marked not to be indexed.
     */
    public function __invoke(SpaShell $shell, int $id): Response
    {
        $work = Work::query()->with(['tags', 'pseudonym'])->find($id);
        $access = $work === null ? null : Gate::forUser(null)->inspect('view', $work);

        if ($access === null || $access->denied()) {
            return $shell->render(
                '<meta name="robots" content="noindex">',
                status: $access === null || $access->status() === 404 ? 404 : 200,
            );
        }

        $url = rtrim(config('app.frontend_url'), '/')."/works/{$work->id}";
        $description = Str::limit(Str::squish(strip_tags((string) $work->summary_html)), 160)
            ?: "{$work->title} by {$work->pseudonym->name}";

        $tagGroups = $work->tags
            ->sortBy(fn (Tag $tag): string => $tag->category->sortOrder().':'.$tag->name_normalized)
            ->groupBy(fn (Tag $tag): string => $tag->category->label());

        $coverUrl = app(CoverService::class)->url($work->cover_path);

        return $shell->render(
            view('pages.work-head', [
                'work' => $work,
                'url' => $url,
                'description' => $description,
                'coverUrl' => $coverUrl,
                'structuredData' => $this->structuredData($work, $url, $description, $coverUrl),
            ])->render(),
            view('pages.work-body', ['work' => $work, 'tagGroups' => $tagGroups])->render(),
        );
    }

    /**
     * Describes the work for search engines as schema.org JSON-LD.
     *
     * @return array<string, mixed>
     */
    private function structuredData(Work $work, string $url, string $description, ?string $coverUrl): array
    {
        $site = rtrim(config('app.frontend_url'), '/');
        $tagsIn = fn (TagCategory ...$categories) => $work->tags
            ->filter(fn (Tag $tag): bool => in_array($tag->category, $categories, true))
            ->pluck('name');

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'CreativeWork',
            'genre' => 'Fan fiction',
            'name' => $work->title,
            'url' => $url,
            'description' => $description,
            'image' => $coverUrl,
            'inLanguage' => $work->language,
            'author' => [
                '@type' => 'Person',
                'name' => $work->pseudonym->name,
                'url' => "{$site}/works?pseudonym={$work->pseudonym->id}",
            ],
            'publisher' => ['@type' => 'Organization', 'name' => config('app.name'), 'url' => $site],
            'datePublished' => $work->published_at?->toAtomString(),
            'dateModified' => ($work->content_updated_at ?? $work->published_at)?->toAtomString(),
            'contentRating' => $tagsIn(TagCategory::Rating)->first(),
            'about' => $tagsIn(TagCategory::Fandom)->map(fn (string $name): array => ['@type' => 'Thing', 'name' => $name])->values()->all() ?: null,
            'character' => $tagsIn(TagCategory::Character)->map(fn (string $name): array => ['@type' => 'Person', 'name' => $name])->values()->all() ?: null,
            'keywords' => $tagsIn(TagCategory::Fandom, TagCategory::Pairing, TagCategory::Character, TagCategory::Freeform)->join(', ') ?: null,
            'isAccessibleForFree' => true,
        ], fn (mixed $value): bool => $value !== null);
    }
}
