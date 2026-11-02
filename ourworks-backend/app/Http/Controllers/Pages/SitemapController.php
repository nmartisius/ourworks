<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Models\Work;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * The most a single sitemap may list.
     */
    private const MAX_URLS = 50000;

    /**
     * The site's public pages, every tag with works a guest can open, and
     * those works, newest first. Adult-rated works and tags are left out:
     * guests can't open them.
     */
    public function __invoke(): Response
    {
        $site = rtrim(config('app.frontend_url'), '/');
        $pages = ['/', '/rules', '/terms', '/privacy', '/legal-notice'];

        $tags = Tag::query()
            ->whereNull('canonical_id')
            ->where('adult', false)
            ->whereHas('works', fn (Builder $query) => $query->visible()->withoutAdultContent())
            ->orderByDesc('work_count')
            ->limit(self::MAX_URLS / 2)
            ->pluck('id');

        $works = Work::query()
            ->visible()
            ->withoutAdultContent()
            ->orderByDesc('content_updated_at')
            ->limit(self::MAX_URLS - count($pages) - $tags->count())
            ->get(['id', 'published_at', 'content_updated_at']);

        return response()
            ->view('pages.sitemap', ['site' => $site, 'pages' => $pages, 'tags' => $tags, 'works' => $works])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
