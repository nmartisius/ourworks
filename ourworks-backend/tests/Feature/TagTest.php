<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class TagTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_list_their_rules_and_presets_in_display_order(): void
    {
        $response = $this->getJson('/api/v1/tags/categories')->assertOk();

        $response->assertJsonPath('data.*.category', ['rating', 'warning', 'fandom', 'pairing', 'character', 'freeform'])
            ->assertJsonPath('data.0.min_per_work', 1)
            ->assertJsonPath('data.0.max_per_work', 1)
            ->assertJsonPath('data.0.presets.*.name', ['General Audiences', 'Teen and Up', 'Mature', 'Explicit', 'Not Rated'])
            ->assertJsonPath('data.1.presets.0.name', 'No Warnings Apply')
            ->assertJsonPath('data.2.is_preset', false)
            ->assertJsonPath('data.2.presets', null);
    }

    public function test_suggestions_offer_only_official_tags_matching_the_prefix_most_used_first(): void
    {
        $popular = $this->tagUsedBy(12, ['category' => 'fandom', 'name' => 'Star Voyage']);
        $official = $this->tagUsedBy(10, ['category' => 'fandom', 'name' => 'Starfall']);
        $this->tagUsedBy(9, ['category' => 'fandom', 'name' => 'Stardust']);
        $this->tagUsedBy(10, ['category' => 'character', 'name' => 'Starla']);

        $this->getJson('/api/v1/tags/suggestions?category=fandom&q=star')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$popular->id, $official->id])
            ->assertJsonPath('data.0.is_official', true)
            ->assertJsonPath('data.0.work_count', 12);
    }

    public function test_preset_tags_are_always_suggested(): void
    {
        $this->getJson('/api/v1/tags/suggestions?category=warning&q=major')
            ->assertOk()
            ->assertJsonPath('data.*.name', ['Major Character Death']);
    }

    public function test_suggestions_treat_wildcards_literally(): void
    {
        $this->tagUsedBy(10, ['category' => 'freeform', 'name' => 'Angst']);

        $this->getJson('/api/v1/tags/suggestions?category=freeform&q='.urlencode('%'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/tags/suggestions?category=freeform&q=__gst')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_suggestions_match_the_middle_of_a_name_after_names_that_start_with_it(): void
    {
        $middle = $this->tagUsedBy(20, ['category' => 'fandom', 'name' => 'Harry Potter']);
        $start = $this->tagUsedBy(10, ['category' => 'fandom', 'name' => 'Potter Puppet Pals']);

        $this->getJson('/api/v1/tags/suggestions?category=fandom&q=POTT')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$start->id, $middle->id]);

        $this->getJson('/api/v1/tags/suggestions?category=fandom&q=ry pot')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$middle->id]);
    }

    #[TestWith(['hary', 'one letter missing'])]
    #[TestWith(['hrary pot', 'two letters swapped'])]
    #[TestWith(['poter', 'a later word, one letter missing'])]
    #[TestWith(['harrry pottre', 'one extra and two swapped'])]
    public function test_suggestions_forgive_typos(string $typed, string $mistake): void
    {
        $tag = $this->tagUsedBy(10, ['category' => 'fandom', 'name' => 'Harry Potter']);

        $this->getJson('/api/v1/tags/suggestions?category=fandom&q='.urlencode($typed))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$tag->id], $mistake);
    }

    public function test_suggestions_rank_exact_matches_above_typos_and_reject_short_or_distant_text(): void
    {
        $typo = $this->tagUsedBy(30, ['category' => 'freeform', 'name' => 'Angst']);
        $exact = $this->tagUsedBy(10, ['category' => 'freeform', 'name' => 'Ange']);

        $this->getJson('/api/v1/tags/suggestions?category=freeform&q=ange')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$exact->id, $typo->id]);

        // Three letters must match exactly; five may be one letter off, not two.
        $this->getJson('/api/v1/tags/suggestions?category=freeform&q=ang')->assertOk()->assertJsonPath('data.*.id', [$typo->id, $exact->id]);
        $this->getJson('/api/v1/tags/suggestions?category=freeform&q=bng')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/tags/suggestions?category=freeform&q=fluff')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_suggestions_require_a_category_and_a_query(): void
    {
        $this->getJson('/api/v1/tags/suggestions')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category', 'q']);
    }

    public function test_lookup_finds_unofficial_tags_by_exact_name_ignoring_case_and_spacing(): void
    {
        $tag = $this->tagUsedBy(1, ['category' => 'freeform', 'name' => 'Rare Pair Week']);
        $this->tagUsedBy(1, ['category' => 'character', 'name' => 'Rare Pair Week']);

        $this->getJson('/api/v1/tags/lookup?category=freeform&name='.urlencode('  rare   PAIR week '))
            ->assertOk()
            ->assertJsonPath('data.id', $tag->id)
            ->assertJsonPath('data.is_official', false);
    }

    public function test_lookup_returns_404_for_a_tag_nobody_has_used(): void
    {
        $this->getJson('/api/v1/tags/lookup?category=freeform&name=Nonexistent')->assertNotFound();
        $this->getJson('/api/v1/tags/lookup?category=freeform&name=Rare')->assertNotFound();
    }

    public function test_tag_can_be_shown(): void
    {
        $tag = $this->tagUsedBy(3, ['category' => 'pairing', 'name' => 'Ada/Grace']);

        $this->getJson("/api/v1/tags/{$tag->id}")
            ->assertOk()
            ->assertJsonPath('data', ['id' => $tag->id, 'category' => 'pairing', 'name' => 'Ada/Grace', 'is_official' => false, 'work_count' => 3]);
    }

    public function test_works_can_be_filtered_by_required_and_excluded_tags(): void
    {
        $fandom = Tag::factory()->create(['category' => 'fandom']);
        $death = Tag::query()->where('name', 'Major Character Death')->sole();
        $safe = Work::factory()->published()->withTags([$fandom])->create();
        Work::factory()->published()->withTags([$fandom, $death])->create();
        Work::factory()->published()->create();

        $this->getJson("/api/v1/works?tags[]={$fandom->id}&exclude_tags[]={$death->id}")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$safe->id]);
    }

    public function test_unused_open_tags_are_pruned_after_a_day(): void
    {
        $stale = Tag::factory()->create(['created_at' => now()->subDays(2)]);
        $fresh = Tag::factory()->create();
        $used = Tag::factory()->create(['created_at' => now()->subDays(2)]);
        Work::factory()->withTags([$used])->create();
        $preset = Tag::query()->where('name', 'Explicit')->sole();

        $this->artisan('model:prune', ['--model' => [Tag::class]])->assertSuccessful();

        $this->assertModelMissing($stale);
        $this->assertModelExists($fresh);
        $this->assertModelExists($used);
        $this->assertModelExists($preset);
    }

    public function test_recounting_every_tag_repairs_drifted_counts(): void
    {
        $tag = $this->tagUsedBy(2, ['category' => 'freeform', 'name' => 'Drifted']);
        $tag->forceFill(['work_count' => 50])->save();

        Tag::refreshWorkCounts();

        $this->assertSame(2, $tag->fresh()->work_count);
    }

    /**
     * @param  array{category: string, name: string}  $attributes
     */
    private function tagUsedBy(int $publishedWorks, array $attributes): Tag
    {
        $tag = Tag::factory()->create($attributes);
        Work::factory()->count($publishedWorks)->published()->withTags([$tag])->create();

        return $tag->fresh();
    }
}
