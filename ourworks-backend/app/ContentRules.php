<?php

namespace App;

use App\Services\MarkdownService;

/**
 * The rules every author agrees to when posting a new work. The text lives in
 * resources/markdown/content-rules.md; bump VERSION whenever it changes, so
 * authors agree to the new rules on their next work.
 *
 * The page shows its own title, so the file has none, and its "#" section
 * headings render as <h2> (MarkdownService starts headings below the page's own).
 */
final class ContentRules
{
    public const VERSION = '2026-10-30.2';

    public static function markdown(): string
    {
        return (string) file_get_contents(resource_path('markdown/content-rules.md'));
    }

    public static function html(): string
    {
        return (string) app(MarkdownService::class)->toHtml(self::markdown());
    }
}
