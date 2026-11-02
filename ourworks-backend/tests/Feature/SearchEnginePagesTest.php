<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SearchEnginePagesTest extends TestCase
{
    use RefreshDatabase;

    private string $index;

    protected function setUp(): void
    {
        parent::setUp();

        $this->index = tempnam(sys_get_temp_dir(), 'index');
        file_put_contents($this->index, <<<'HTML'
            <!doctype html>
            <html lang="en">
              <head>
                <title>OurWorks</title>
                <meta name="description" content="Read and share fan fiction." />
                <script type="module" src="/assets/index.js"></script>
              </head>
              <body>
                <div id="app"></div>
              </body>
            </html>
            HTML);
        config(['app.frontend_index' => $this->index, 'app.frontend_url' => 'https://ourworks.example']);
    }

    protected function tearDown(): void
    {
        unlink($this->index);

        parent::tearDown();
    }

    public function test_a_work_page_has_its_title_summary_and_tags_but_no_chapter_text(): void
    {
        $work = $this->workRated('Teen and Up', ['title' => 'Salt & Iron', 'summary' => 'Two *sailors* and a storm.']);
        $work->chapters()->sole()->update(['body' => 'The secret chapter text.']);

        $this->get("/works/{$work->id}")
            ->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertSee('<title>Salt &amp; Iron — '.config('app.name').'</title>', escape: false)
            ->assertSee('<meta name="description" content="Two sailors and a storm.">', escape: false)
            ->assertSee('<link rel="canonical" href="https://ourworks.example/works/'.$work->id.'">', escape: false)
            ->assertSee('<em>sailors</em>', escape: false)
            ->assertSee('Teen and Up')
            ->assertSee('/assets/index.js')
            ->assertDontSee('<title>OurWorks</title>', escape: false)
            ->assertDontSee('Read and share fan fiction.')
            ->assertDontSee('secret chapter text')
            ->assertCookieMissing(config('session.cookie'));
    }

    public function test_adult_works_are_not_described_or_indexed(): void
    {
        $work = $this->workRated('Explicit', ['title' => 'Kept for grown-ups']);

        $this->get("/works/{$work->id}")
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex">', escape: false)
            ->assertSee('Read and share fan fiction.')
            ->assertDontSee('Kept for grown-ups');
    }

    public function test_drafts_hidden_and_missing_works_answer_404(): void
    {
        $draft = Work::factory()->create(['title' => 'Unfinished']);
        $hidden = $this->workRated('General Audiences', ['title' => 'Taken down']);
        $hidden->hide('Spam');

        foreach ([$draft->id, $hidden->id, 999999] as $id) {
            $this->get("/works/{$id}")
                ->assertNotFound()
                ->assertSee('<meta name="robots" content="noindex">', escape: false)
                ->assertDontSee('Unfinished')
                ->assertDontSee('Taken down');
        }
    }

    public function test_the_sitemap_lists_works_guests_can_open(): void
    {
        $listed = $this->workRated('General Audiences');
        $adult = $this->workRated('Mature');
        $draft = Work::factory()->create();

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>https://ourworks.example/works</loc>', escape: false)
            ->assertSee("<loc>https://ourworks.example/works/{$listed->id}</loc>", escape: false)
            ->assertDontSee("/works/{$adult->id}<", escape: false)
            ->assertDontSee("/works/{$draft->id}<", escape: false);
    }

    public function test_robots_txt_keeps_crawlers_out_of_chapters_and_points_to_the_sitemap(): void
    {
        $this->get('/robots.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('Disallow: /works/*/chapters')
            ->assertSee('Disallow: /api/v1/works/*/chapters')
            ->assertSee('Sitemap: https://ourworks.example/sitemap.xml');
    }

    #[TestWith(['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)'])]
    #[TestWith(['Mozilla/5.0 (compatible; ClaudeBot/1.0; +claudebot@anthropic.com)'])]
    #[TestWith(['CCBot/2.0 (https://commoncrawl.org/faq/)'])]
    public function test_ai_crawlers_cannot_read_chapters(string $userAgent): void
    {
        $work = $this->workRated('General Audiences');
        $chapter = $work->chapters()->sole();

        $this->getJson("/api/v1/works/{$work->id}/chapters/{$chapter->id}", ['User-Agent' => $userAgent])->assertForbidden();
        $this->getJson("/api/v1/works/{$work->id}", ['User-Agent' => $userAgent])->assertOk();
    }

    public function test_readers_and_search_engines_can_still_read_chapters(): void
    {
        $work = $this->workRated('General Audiences');
        $chapter = $work->chapters()->sole();

        foreach (['Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'] as $userAgent) {
            $this->getJson("/api/v1/works/{$work->id}/chapters/{$chapter->id}", ['User-Agent' => $userAgent])->assertOk();
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function workRated(string $rating, array $attributes = []): Work
    {
        return Work::factory()
            ->published()
            ->withTags([Tag::query()->where('category', 'rating')->where('name', $rating)->sole()])
            ->create($attributes);
    }
}
