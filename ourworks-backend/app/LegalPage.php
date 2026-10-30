<?php

namespace App;

use App\Services\MarkdownService;

/**
 * The site's legal pages. Each one's text is a Markdown file in
 * resources/markdown/; change its version when the text changes.
 *
 * Like the content rules, the files have no title (the page shows one) and
 * their "#" section headings render as <h2>.
 */
enum LegalPage: string
{
    case Terms = 'terms';

    case Privacy = 'privacy';

    case LegalNotice = 'legal-notice';

    public function title(): string
    {
        return match ($this) {
            self::Terms => 'Terms of Service',
            self::Privacy => 'Privacy Policy',
            self::LegalNotice => 'Legal notice',
        };
    }

    /**
     * When the text last changed. New accounts record the terms version they accepted.
     */
    public function version(): string
    {
        return match ($this) {
            self::Terms => '2026-10-30',
            self::Privacy => '2026-10-30',
            self::LegalNotice => '2026-10-30',
        };
    }

    public function html(): string
    {
        $markdown = (string) file_get_contents(resource_path("markdown/{$this->value}.md"));

        return (string) app(MarkdownService::class)->toHtml($markdown);
    }
}
