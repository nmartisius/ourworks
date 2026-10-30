<?php

namespace Tests\Feature\Moderation;

use App\ContentRules;
use App\Models\Tag;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_users_cannot_manage_tags(): void
    {
        $tag = Tag::factory()->create();

        $this->actingAs(User::factory()->create())->putJson("/api/v1/moderation/tags/{$tag->id}", ['name' => 'x'])->assertForbidden();
    }

    public function test_moderator_can_rename_a_tag(): void
    {
        $tag = Tag::factory()->create(['category' => 'fandom', 'name' => 'Harry Poter']);

        $this->actingAs(User::factory()->moderator()->create())->putJson("/api/v1/moderation/tags/{$tag->id}", ['name' => ' Harry  Potter '])
            ->assertOk()
            ->assertJsonPath('data.name', 'Harry Potter');

        $this->assertDatabaseHas('moderation_actions', ['action' => 'tag.renamed', 'subject_id' => $tag->id]);
    }

    public function test_renaming_onto_an_existing_tag_suggests_merging(): void
    {
        Tag::factory()->create(['category' => 'fandom', 'name' => 'Harry Potter']);
        $typo = Tag::factory()->create(['category' => 'fandom', 'name' => 'Harry Poter']);

        $this->actingAs(User::factory()->moderator()->create())->putJson("/api/v1/moderation/tags/{$typo->id}", ['name' => 'harry potter'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'Merge the two instead.']);
    }

    public function test_preset_tags_cannot_be_changed(): void
    {
        $preset = Tag::query()->where('name', 'Explicit')->sole();

        $this->actingAs(User::factory()->moderator()->create())->putJson("/api/v1/moderation/tags/{$preset->id}", ['name' => 'Spicy'])
            ->assertUnprocessable();

        $this->assertSame('Explicit', $preset->fresh()->name);
    }

    public function test_official_status_can_be_forced_either_way_or_reset(): void
    {
        $rare = Tag::factory()->create(['category' => 'freeform', 'name' => 'Rare Pair']);
        $popular = Tag::factory()->create(['category' => 'freeform', 'name' => 'Rude Word']);
        Work::factory()->count(10)->published()->withTags([$popular])->create();
        $moderator = User::factory()->moderator()->create();

        $this->actingAs($moderator)->putJson("/api/v1/moderation/tags/{$rare->id}", ['official_override' => true])->assertJsonPath('data.is_official', true);
        $this->actingAs($moderator)->putJson("/api/v1/moderation/tags/{$popular->id}", ['official_override' => false])->assertJsonPath('data.is_official', false);

        $this->getJson('/api/v1/tags/suggestions?category=freeform&q=r')->assertJsonPath('data.*.name', ['Rare Pair']);

        $this->actingAs($moderator)->putJson("/api/v1/moderation/tags/{$popular->id}", ['official_override' => null])->assertJsonPath('data.is_official', true);
    }

    public function test_merging_moves_works_and_leaves_a_synonym_that_new_works_resolve_to(): void
    {
        $typo = Tag::factory()->create(['category' => 'fandom', 'name' => 'Harry Poter']);
        $canonical = Tag::factory()->create(['category' => 'fandom', 'name' => 'Harry Potter']);
        $both = Work::factory()->published()->withTags([$typo, $canonical])->create();
        $typoOnly = Work::factory()->published()->withTags([$typo])->create();

        $this->actingAs(User::factory()->moderator()->create())->postJson("/api/v1/moderation/tags/{$typo->id}/merge", ['into_id' => $canonical->id])
            ->assertOk()
            ->assertJsonPath('data.id', $canonical->id)
            ->assertJsonPath('data.work_count', 2)
            ->assertJsonPath('data.synonyms.0.name', 'Harry Poter');

        $this->assertSame([$canonical->id], $both->tags()->pluck('tags.id')->all());
        $this->assertSame([$canonical->id], $typoOnly->tags()->pluck('tags.id')->all());
        $this->assertSame(0, $typo->fresh()->work_count);

        $author = User::factory()->create();
        $this->actingAs($author)->postJson('/api/v1/works', [
            'content_rules_version' => ContentRules::VERSION,
            'pseudonym_id' => $author->pseudonyms()->sole()->id,
            'title' => 'New',
            'tags' => [
                ['category' => 'rating', 'name' => 'Mature'],
                ['category' => 'warning', 'name' => 'No Warnings Apply'],
                ['category' => 'fandom', 'name' => 'harry poter'],
            ],
        ])->assertCreated()->assertJsonPath('data.tags.2.name', 'Harry Potter');

        $this->getJson('/api/v1/tags/lookup?category=fandom&name=Harry%20Poter')->assertJsonPath('data.id', $canonical->id);
    }

    public function test_tags_merge_only_within_their_category(): void
    {
        $fandom = Tag::factory()->create(['category' => 'fandom']);
        $character = Tag::factory()->create(['category' => 'character']);

        $this->actingAs(User::factory()->moderator()->create())->postJson("/api/v1/moderation/tags/{$fandom->id}/merge", ['into_id' => $character->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['into_id' => 'same category']);
    }

    public function test_synonyms_are_never_pruned(): void
    {
        $typo = Tag::factory()->create(['category' => 'fandom', 'created_at' => now()->subDays(3)]);
        $canonical = Tag::factory()->create(['category' => 'fandom', 'created_at' => now()->subDays(3)]);
        $typo->canonical()->associate($canonical)->save();

        $this->artisan('model:prune', ['--model' => [Tag::class]])->assertSuccessful();

        $this->assertModelExists($typo);
        $this->assertModelExists($canonical);
    }

    public function test_moderators_can_list_unofficial_tags_and_synonyms(): void
    {
        $unofficial = Tag::factory()->create(['category' => 'freeform', 'name' => 'Obscure Trope']);

        $this->actingAs(User::factory()->moderator()->create())->getJson('/api/v1/moderation/tags?filter=unofficial&q=obscure')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$unofficial->id]);
    }
}
