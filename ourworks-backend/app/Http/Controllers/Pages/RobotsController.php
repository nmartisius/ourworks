<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

class RobotsController extends Controller
{
    /**
     * Crawlers may read works' pages (title, summary, tags) but never chapter
     * text, in the app or the API, since writers may not want it used by search
     * engines' AI answers or for training. Account and editing pages are
     * skipped too. The API stays open where the app needs it to draw a work's page.
     *
     * This only asks; BlockAiCrawlers enforces it for AI crawlers that say who they are.
     */
    public function __invoke(): Response
    {
        $site = rtrim(config('app.frontend_url'), '/');

        $rules = <<<TXT
            User-agent: *
            Disallow: /works/*/chapters
            Disallow: /works/new
            Disallow: /works/*/edit
            Disallow: /account
            Disallow: /my-works
            Disallow: /appeals
            Disallow: /moderation
            Disallow: /verify-email
            Disallow: /confirm-email
            Disallow: /reset-password
            Disallow: /storage/chapter-images/
            Disallow: /api/
            Allow: /api/v1/works
            Allow: /api/v1/tags
            Allow: /api/v1/config
            Allow: /api/v1/user
            Disallow: /api/v1/works/*/chapters

            Sitemap: {$site}/sitemap.xml

            TXT;

        return response($rules)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
