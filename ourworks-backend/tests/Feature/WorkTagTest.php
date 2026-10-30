<?php

namespace Tests\Feature;

use App\ContentRules;
use App\Models\Tag;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WorkTagTest extends TestCase
{
    use RefreshDatabase;

    private const RATING = ['category' => 'rating', 'name' => 'Teen and Up'];

    private const NO_WARNINGS = ['category' => 'warning', 'name' => 'No Warnings Apply'];

    public function test_open_tags_are_shared_case_insensitively_and_keep_the_first_spelling(): void
    {
        $this->createWork([self::RATING, self::NO_WARNINGS, ['category' => 'freeform', 'name' => 'Found Family']]);

        $this->createWork([
            self::RATING,
            self::NO_WARNINGS,
            ['category' => 'freeform', 'name' => 'found family'],
            ['category' => 'freeform', 'name' => 'FOUND FAMILY'],
            ['category' => 'character', 'name' => 'found family'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.tags.*.name', ['Teen and Up', 'No Warnings Apply', 'found family', 'Found Family']);

        $this->assertSame(2, Tag::query()->whereIn('category', ['freeform', 'character'])->count());
    }

    public function test_preset_tags_match_case_insensitively_and_are_never_duplicated(): void
    {
        $presetCount = Tag::query()->count();

        $this->createWork([['category' => 'rating', 'name' => 'teen AND up'], ['category' => 'warning', 'name' => 'no warnings apply']])
            ->assertCreated()
            ->assertJsonPath('data.tags.*.name', ['Teen and Up', 'No Warnings Apply']);

        $this->assertSame($presetCount, Tag::query()->count());
    }

    /**
     * @return array<string, array{list<array{category: string, name: string}>, string}>
     */
    public static function invalidTagLists(): array
    {
        $rating = self::RATING;
        $noWarnings = self::NO_WARNINGS;

        return [
            'no rating' => [[$noWarnings], 'Choose exactly one rating.'],
            'two ratings' => [[$rating, ['category' => 'rating', 'name' => 'Explicit'], $noWarnings], 'Choose exactly one rating.'],
            'no warning' => [[$rating], 'Choose at least one content warning, or "No Warnings Apply".'],
            'made-up rating' => [[['category' => 'rating', 'name' => 'Very Spicy'], $noWarnings], '"Very Spicy" is not one of the rating options.'],
            'made-up warning' => [[$rating, ['category' => 'warning', 'name' => 'Spiders']], '"Spiders" is not one of the content warnings options.'],
            'no warnings plus a warning' => [
                [$rating, $noWarnings, ['category' => 'warning', 'name' => 'Major Character Death']],
                '"No Warnings Apply" cannot be combined with other warnings.',
            ],
        ];
    }

    /**
     * @param  list<array{category: string, name: string}>  $tags
     */
    #[DataProvider('invalidTagLists')]
    public function test_rejects_tag_lists_that_break_the_category_rules(array $tags, string $message): void
    {
        $tagCount = Tag::query()->count();

        $this->createWork($tags)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tags' => $message]);

        $this->assertSame($tagCount, Tag::query()->count());
    }

    public function test_specific_warnings_can_be_combined(): void
    {
        $this->createWork([
            self::RATING,
            ['category' => 'warning', 'name' => 'Author Chose Not to Warn'],
            ['category' => 'warning', 'name' => 'Major Character Death'],
        ])->assertCreated();
    }

    public function test_tags_cannot_contain_commas(): void
    {
        $this->createWork([self::RATING, self::NO_WARNINGS, ['category' => 'freeform', 'name' => 'angst, fluff']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tags.2.name' => 'Tags cannot contain commas.']);
    }

    public function test_open_tags_are_limited_to_75(): void
    {
        $tags = array_map(fn (int $i): array => ['category' => 'freeform', 'name' => "tag {$i}"], range(1, 76));

        $this->createWork([self::RATING, self::NO_WARNINGS, ...$tags])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tags' => 'A work can have at most 75 tags besides its rating and warnings.']);

        $this->createWork([self::RATING, self::NO_WARNINGS, ...array_slice($tags, 0, 75)])->assertCreated();
    }

    public function test_sending_tags_replaces_the_whole_list_and_must_still_be_valid(): void
    {
        $work = Work::factory()->withTags([Tag::factory()->create(['category' => 'fandom', 'name' => 'Old Fandom'])])->create();
        $author = $work->pseudonym->user;

        $this->actingAs($author)->putJson("/api/v1/works/{$work->id}", ['tags' => [self::NO_WARNINGS]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tags' => 'Choose exactly one rating.']);

        $this->actingAs($author)->putJson("/api/v1/works/{$work->id}", ['tags' => [self::RATING, self::NO_WARNINGS, ['category' => 'fandom', 'name' => 'New Fandom']]])
            ->assertOk()
            ->assertJsonPath('data.tags.*.name', ['Teen and Up', 'No Warnings Apply', 'New Fandom']);
    }

    public function test_tag_work_counts_include_only_published_works(): void
    {
        $tag = Tag::factory()->create();
        $work = Work::factory()->published()->withTags([$tag])->create();
        Work::factory()->withTags([$tag])->create();
        $author = $work->pseudonym->user;

        $this->assertSame(1, $tag->fresh()->work_count);

        $this->actingAs($author)->putJson("/api/v1/works/{$work->id}", ['published' => false])->assertOk();
        $this->assertSame(0, $tag->fresh()->work_count);

        $this->actingAs($author)->putJson("/api/v1/works/{$work->id}", ['published' => true])->assertOk();
        $this->assertSame(1, $tag->fresh()->work_count);

        $this->actingAs($author)->putJson("/api/v1/works/{$work->id}", ['tags' => [self::RATING, self::NO_WARNINGS]])->assertOk();
        $this->assertSame(0, $tag->fresh()->work_count);
        $this->assertSame(1, Tag::query()->where('name', 'Teen and Up')->sole()->work_count);

        $this->actingAs($author)->deleteJson("/api/v1/works/{$work->id}")->assertNoContent();
        $this->assertSame(0, Tag::query()->where('name', 'Teen and Up')->sole()->work_count);
    }

    /**
     * @param  list<array{category: string, name: string}>  $tags
     */
    private function createWork(array $tags): TestResponse
    {
        $user = User::factory()->create();

        return $this->actingAs($user)->postJson('/api/v1/works', [
            'content_rules_version' => ContentRules::VERSION,
            'pseudonym_id' => $user->pseudonyms()->sole()->id,
            'title' => 'Tagged',
            'tags' => $tags,
        ]);
    }
}
