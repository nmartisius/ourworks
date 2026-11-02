<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Models\Work;
use App\Services\SpaShell;
use App\TagCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

class HomePageController extends Controller
{
    /**
     * What the site is, said after its name in the home page's title and in
     * search results.
     */
    private const TAGLINE = 'Fanfiction Archive';

    /**
     * How many of the newest works the page lists.
     */
    private const MAX_WORKS = 30;

    /**
     * How many fandoms the page links to.
     */
    private const MAX_FANDOMS = 30;

    /**
     * The home page (also served at /works, the app's browse page) with the
     * newest works guests can open, the most-used fandoms, and the site's
     * name and description as structured data for search results.
     *
     * Filtered or paged views get the plain app, not indexed: tag pages and
     * the sitemap already cover what they show.
     */
    public function __invoke(Request $request, SpaShell $shell): Response
    {
        if ($request->query() !== []) {
            return $shell->render('<meta name="robots" content="noindex">');
        }

        $site = rtrim(config('app.frontend_url'), '/');
        $description = config('app.name').' is a fanfiction archive: read and share stories,'
            .' and browse works by fandom, pairing, character and trope.';

        $works = Work::query()
            ->visible()
            ->withoutAdultContent()
            ->with(['pseudonym', 'tags'])
            ->orderByDesc('content_updated_at')
            ->limit(self::MAX_WORKS)
            ->get();

        $fandoms = Tag::query()
            ->where('category', TagCategory::Fandom)
            ->whereNull('canonical_id')
            ->where('adult', false)
            ->whereHas('works', fn (Builder $query) => $query->visible()->withoutAdultContent())
            ->orderByDesc('work_count')
            ->limit(self::MAX_FANDOMS)
            ->get();

        return $shell->render(
            view('pages.home-head', [
                'title' => config('app.name').' — '.self::TAGLINE,
                'url' => "{$site}/",
                'description' => $description,
                'structuredData' => $this->structuredData($site, $description, $works),
            ])->render(),
            view('pages.home-body', ['description' => $description, 'works' => $works, 'fandoms' => $fandoms])->render(),
        );
    }

    /**
     * The site, who runs it, and the works on the page, as schema.org JSON-LD.
     * Search engines take the site's name in results from the WebSite entry.
     *
     * @param  Collection<int, Work>  $works
     * @return array<string, mixed>
     */
    private function structuredData(string $site, string $description, Collection $works): array
    {
        $organization = array_filter([
            '@type' => 'Organization',
            '@id' => "{$site}/#organization",
            'name' => config('app.name'),
            'url' => "{$site}/",
            'sameAs' => array_values(array_filter([config('services.discord.invite_url')])) ?: null,
        ]);

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'WebSite',
                    '@id' => "{$site}/#website",
                    'name' => config('app.name'),
                    'alternateName' => config('app.name').' '.self::TAGLINE,
                    'url' => "{$site}/",
                    'description' => $description,
                    'inLanguage' => 'en',
                    'publisher' => ['@id' => "{$site}/#organization"],
                ],
                $organization,
                [
                    '@type' => 'CollectionPage',
                    '@id' => "{$site}/#page",
                    'url' => "{$site}/",
                    'name' => 'Fan fiction on '.config('app.name'),
                    'isPartOf' => ['@id' => "{$site}/#website"],
                    'mainEntity' => [
                        '@type' => 'ItemList',
                        'itemListElement' => $works->values()->map(fn (Work $work, int $index): array => [
                            '@type' => 'ListItem',
                            'position' => $index + 1,
                            'url' => "{$site}/works/{$work->id}",
                            'name' => $work->title,
                        ])->all(),
                    ],
                ],
            ],
        ];
    }
}
