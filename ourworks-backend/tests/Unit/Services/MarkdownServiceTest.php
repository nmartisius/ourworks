<?php

namespace Tests\Unit\Services;

use App\Services\MarkdownService;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class MarkdownServiceTest extends TestCase
{
    #[TestWith(['<p>It was a dark and stormy night.</p>', 7])]
    #[TestWith(['<p>Don’t over-think it, we’re fine.</p>', 5])]
    #[TestWith(['<p>one</p>\n<p>two<br />\nthree</p>', 3])]
    #[TestWith(['<p>Tom &amp; Jerry</p>', 2])]
    #[TestWith(['<p>こんにちは世界</p>', 7])]
    #[TestWith(['<p>Ünïcödé naïve café</p>', 3])]
    #[TestWith(['', 0])]
    public function test_counts_words_in_rendered_html(string $html, int $expected): void
    {
        $this->assertSame($expected, MarkdownService::countWords(str_replace('\n', "\n", $html)));
    }
}
