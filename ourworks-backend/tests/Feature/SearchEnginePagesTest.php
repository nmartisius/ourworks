<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\Work;
use App\TagCategory;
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

    public function test_the_home_page_names_the_site_and_lists_works_and_fandoms_guests_can_open(): void
    {
        config(['services.discord.invite_url' => 'https://discord.gg/example']);
        $fandom = Tag::factory()->create(['category' => TagCategory::Fandom, 'name' => 'Sea Shanties']);
        $adultFandom = Tag::factory()->create(['category' => TagCategory::Fandom, 'name' => 'Grown-up Shanties']);
        $listed = $this->workRated('General Audiences', ['title' => 'Haul Away', 'summary' => 'A *rousing* tale.'], [$fandom]);
        $listed->chapters()->sole()->update(['body' => 'The secret chapter text.']);
        $this->workRated('Explicit', ['title' => 'Kept for grown-ups'], [$adultFandom]);

        foreach (['/', '/works'] as $path) {
            $response = $this->get($path)
                ->assertOk()
                ->assertSee('<title>'.config('app.name').' — Fanfiction Archive</title>', escape: false)
                ->assertSee('<link rel="canonical" href="https://ourworks.example/">', escape: false)
                ->assertSee("<a href=\"/works/{$listed->id}\">Haul Away</a>", escape: false)
                ->assertSee("<a href=\"/tags/{$fandom->id}\">Sea Shanties</a>", escape: false)
                ->assertSee('<em>rousing</em>', escape: false)
                ->assertDontSee('Kept for grown-ups')
                ->assertDontSee('Grown-up Shanties')
                ->assertDontSee('secret chapter text')
                ->assertDontSee('noindex')
                ->assertCookieMissing(config('session.cookie'));

            preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $response->getContent(), $match);
            [$website, $organization, $page] = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];

            $this->assertSame(['WebSite', config('app.name'), 'https://ourworks.example/'], [$website['@type'], $website['name'], $website['url']]);
            $this->assertSame(config('app.name').' Fanfiction Archive', $website['alternateName']);
            $this->assertSame(['https://discord.gg/example'], $organization['sameAs']);
            $this->assertSame("https://ourworks.example/works/{$listed->id}", $page['mainEntity']['itemListElement'][0]['url']);
        }
    }

    public function test_filtered_browse_views_are_not_indexed(): void
    {
        $this->get('/works?tags=1')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex">', escape: false)
            ->assertSee('Read and share fan fiction.');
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

    public function test_a_work_page_describes_the_work_to_search_engines_and_links_its_tags(): void
    {
        $fandom = Tag::factory()->create(['category' => TagCategory::Fandom, 'name' => 'Sea Shanties']);
        $character = Tag::factory()->create(['category' => TagCategory::Character, 'name' => 'Old Tom</script>']);
        $work = $this->workRated('Teen and Up', ['title' => 'Salt & Iron'], [$fandom, $character]);

        $response = $this->get("/works/{$work->id}")->assertOk();

        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $response->getContent(), $match);
        $data = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('CreativeWork', $data['@type']);
        $this->assertSame('Salt & Iron', $data['name']);
        $this->assertSame($work->pseudonym->name, $data['author']['name']);
        $this->assertSame('Teen and Up', $data['contentRating']);
        $this->assertSame([['@type' => 'Thing', 'name' => 'Sea Shanties']], $data['about']);
        $this->assertSame('Sea Shanties, Old Tom</script>', $data['keywords']);
        $response
            ->assertSee('<meta property="article:tag" content="Sea Shanties">', escape: false)
            ->assertSee("<a href=\"/tags/{$fandom->id}\">Sea Shanties</a>", escape: false);
    }

    public function test_a_tag_page_lists_summaries_of_works_guests_can_open(): void
    {
        $fandom = Tag::factory()->create(['category' => TagCategory::Fandom, 'name' => 'Sea Shanties']);
        $listed = $this->workRated('General Audiences', ['title' => 'Haul Away', 'summary' => 'A *rousing* tale.'], [$fandom]);
        $listed->chapters()->sole()->update(['body' => 'The secret chapter text.']);
        $this->workRated('Explicit', ['title' => 'Kept for grown-ups'], [$fandom]);

        $this->get("/tags/{$fandom->id}")
            ->assertOk()
            ->assertSee('<title>Sea Shanties fan fiction — '.config('app.name').'</title>', escape: false)
            ->assertSee('<link rel="canonical" href="https://ourworks.example/tags/'.$fandom->id.'">', escape: false)
            ->assertSee('Read 1 fan fiction work tagged')
            ->assertSee("<a href=\"/works/{$listed->id}\">Haul Away</a>", escape: false)
            ->assertSee('<em>rousing</em>', escape: false)
            ->assertDontSee('Kept for grown-ups')
            ->assertDontSee('secret chapter text')
            ->assertDontSee('noindex')
            ->assertCookieMissing(config('session.cookie'));
    }

    public function test_tags_without_works_for_guests_are_not_indexed(): void
    {
        $unused = Tag::factory()->create();
        $adultOnly = Tag::factory()->create();
        $this->workRated('Mature', ['title' => 'Kept for grown-ups'], [$adultOnly]);
        $explicit = Tag::query()->where('category', 'rating')->where('name', 'Explicit')->sole();

        foreach ([$unused, $adultOnly, $explicit] as $tag) {
            $this->get("/tags/{$tag->id}")
                ->assertOk()
                ->assertSee('<meta name="robots" content="noindex">', escape: false)
                ->assertDontSee('Kept for grown-ups');
        }

        $this->get('/tags/999999')->assertNotFound();
    }

    public function test_a_synonym_tag_page_redirects_to_the_tag_it_was_merged_into(): void
    {
        $canonical = Tag::factory()->create(['category' => TagCategory::Fandom]);
        $synonym = Tag::factory()->create(['category' => TagCategory::Fandom, 'canonical_id' => $canonical->id]);

        $this->get("/tags/{$synonym->id}")->assertRedirect("https://ourworks.example/tags/{$canonical->id}")->assertStatus(301);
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
        $fandom = Tag::factory()->create();
        $adultOnly = Tag::factory()->create();
        $listed->tags()->attach($fandom);
        $adult->tags()->attach($adultOnly);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>https://ourworks.example/</loc>', escape: false)
            ->assertSee("<loc>https://ourworks.example/works/{$listed->id}</loc>", escape: false)
            ->assertDontSee("/works/{$adult->id}<", escape: false)
            ->assertDontSee("/works/{$draft->id}<", escape: false)
            ->assertSee("<loc>https://ourworks.example/tags/{$fandom->id}</loc>", escape: false)
            ->assertDontSee("/tags/{$adultOnly->id}<", escape: false);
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
     * @param  list<Tag>  $tags
     */
    private function workRated(string $rating, array $attributes = [], array $tags = []): Work
    {
        return Work::factory()
            ->published()
            ->withTags([Tag::query()->where('category', 'rating')->where('name', $rating)->sole(), ...$tags])
            ->create($attributes);
    }
}
