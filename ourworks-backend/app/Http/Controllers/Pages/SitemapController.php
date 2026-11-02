<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\Work;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * The most a single sitemap may list.
     */
    private const MAX_URLS = 50000;

    /**
     * The site's public pages and every work a guest can open, newest first.
     * Adult-rated works are left out: guests can't open them.
     */
    public function __invoke(): Response
    {
        $site = rtrim(config('app.frontend_url'), '/');
        $pages = ['/works', '/rules', '/terms', '/privacy', '/legal-notice'];

        $works = Work::query()
            ->visible()
            ->withoutAdultContent()
            ->orderByDesc('content_updated_at')
            ->limit(self::MAX_URLS - count($pages))
            ->get(['id', 'published_at', 'content_updated_at']);

        return response()
            ->view('pages.sitemap', ['site' => $site, 'pages' => $pages, 'works' => $works])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
