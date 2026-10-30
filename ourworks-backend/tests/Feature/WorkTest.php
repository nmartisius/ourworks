<?php

namespace Tests\Feature;

use App\ContentRules;
use App\Models\Chapter;
use App\Models\Pseudonym;
use App\Models\Tag;
use App\Models\User;
use App\Models\Work;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_create_works(): void
    {
        $this->postJson('/api/v1/works', [])->assertUnauthorized();
    }

    public function test_unverified_users_cannot_create_works(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->postJson('/api/v1/works', $this->workPayload($user))->assertForbidden();
    }

    public function test_user_can_create_a_draft_work_with_tags(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/works', [
            ...$this->workPayload($user),
            'summary' => 'A *quiet* story.',
            'tags' => [
                ['category' => 'freeform', 'name' => '  Slow   Burn '],
                ['category' => 'fandom', 'name' => 'Original Work'],
                ...$this->workPayload($user)['tags'],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.title', 'The Long Way Round')
            ->assertJsonPath('data.summary', 'A *quiet* story.')
            ->assertJsonPath('data.summary_html', "<p>A <em>quiet</em> story.</p>\n")
            ->assertJsonPath('data.language', 'en')
            ->assertJsonPath('data.published_at', null)
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.tags.*.name', ['Teen and Up', 'No Warnings Apply', 'Original Work', 'Slow Burn']);

        $work = Work::query()->sole();
        $this->assertSame($user->pseudonyms()->sole()->id, $work->pseudonym_id);
        $this->assertFalse($work->isPublished());
    }

    public function test_required_fields_are_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/works', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pseudonym_id', 'title', 'tags' => 'Choose a rating and content warnings.']);
    }

    public function test_work_cannot_be_credited_to_someone_elses_pseudonym(): void
    {
        $user = User::factory()->create();
        $someoneElses = User::factory()->create()->pseudonyms()->sole();

        $this->actingAs($user)->postJson('/api/v1/works', [...$this->workPayload($user), 'pseudonym_id' => $someoneElses->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pseudonym_id' => 'Choose one of your own pseudonyms.']);
    }

    public function test_draft_works_are_hidden_from_everyone_but_their_author(): void
    {
        $draft = Work::factory()->create();

        $this->getJson("/api/v1/works/{$draft->id}")->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson("/api/v1/works/{$draft->id}")->assertNotFound();
        $this->actingAs($draft->pseudonym->user)->getJson("/api/v1/works/{$draft->id}")->assertOk();
    }

    public function test_listing_shows_only_published_works_without_owner_details(): void
    {
        $published = Work::factory()->published()->create();
        Work::factory()->create();

        $this->getJson('/api/v1/works')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$published->id])
            ->assertJsonPath('data.0.pseudonym', [
                'id' => $published->pseudonym->id,
                'name' => $published->pseudonym->name,
                'avatar_url' => null,
            ])
            ->assertJsonPath('data.0.can_edit', false)
            ->assertJsonMissingPath('data.0.summary')
            ->assertJsonMissingPath('data.0.pseudonym.user_id');
    }

    public function test_listing_can_be_filtered_by_pseudonym(): void
    {
        Work::factory()->published()->create();
        $other = Work::factory()->published()->create();

        $this->getJson("/api/v1/works?pseudonym={$other->pseudonym_id}")->assertJsonPath('data.*.id', [$other->id]);
    }

    public function test_work_with_no_published_chapter_cannot_be_published(): void
    {
        $work = Work::factory()->create();
        Chapter::factory()->for($work)->create();

        $this->actingAs($work->pseudonym->user)->putJson("/api/v1/works/{$work->id}", ['published' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['published' => 'Publish at least one chapter before publishing the work.']);

        $this->assertFalse($work->fresh()->isPublished());
    }

    public function test_user_can_publish_and_unpublish_a_work(): void
    {
        $work = Work::factory()->create();
        Chapter::factory()->for($work)->published()->create();
        $author = $work->pseudonym->user;

        $this->actingAs($author)->putJson("/api/v1/works/{$work->id}", ['published' => true])
            ->assertOk()
            ->assertJsonPath('data.chapter_count', 1);
        $this->assertTrue($work->fresh()->isPublished());
        $this->assertNotNull($work->fresh()->content_updated_at);

        $this->actingAs($author)->putJson("/api/v1/works/{$work->id}", ['published' => false])->assertOk();
        $this->assertFalse($work->fresh()->isPublished());
    }

    public function test_update_changes_only_the_fields_sent(): void
    {
        $work = Work::factory()->withTags([Tag::factory()->create()])->create(['title' => 'Old title', 'summary' => 'Kept.']);

        $this->actingAs($work->pseudonym->user)->putJson("/api/v1/works/{$work->id}", ['title' => 'New title'])
            ->assertOk()
            ->assertJsonPath('data.title', 'New title')
            ->assertJsonPath('data.summary', 'Kept.')
            ->assertJsonCount(1, 'data.tags');
    }

    public function test_user_can_move_a_work_to_another_of_their_pseudonyms(): void
    {
        $work = Work::factory()->create();
        $other = Pseudonym::factory()->for($work->pseudonym->user)->create();

        $this->actingAs($work->pseudonym->user)->putJson("/api/v1/works/{$work->id}", ['pseudonym_id' => $other->id])
            ->assertOk()
            ->assertJsonPath('data.pseudonym.id', $other->id);
    }

    public function test_user_cannot_change_someone_elses_work_and_gets_404(): void
    {
        $work = Work::factory()->published()->create(['title' => 'Theirs']);
        $intruder = User::factory()->create();

        $this->actingAs($intruder)->putJson("/api/v1/works/{$work->id}", ['title' => 'Mine now'])->assertNotFound();
        $this->actingAs($intruder)->deleteJson("/api/v1/works/{$work->id}")->assertNotFound();

        $this->assertSame('Theirs', $work->fresh()->title);
    }

    public function test_user_can_delete_a_work_with_its_chapters(): void
    {
        $work = Work::factory()->published()->create();
        $chapter = $work->chapters()->sole();

        $this->actingAs($work->pseudonym->user)->deleteJson("/api/v1/works/{$work->id}")->assertNoContent();

        $this->assertModelMissing($work);
        $this->assertModelMissing($chapter);
    }

    public function test_users_own_works_list_includes_drafts_from_all_their_pseudonyms_only(): void
    {
        $user = User::factory()->create();
        $draft = Work::factory()->for($user->pseudonyms()->sole())->create();
        $published = Work::factory()->for(Pseudonym::factory()->for($user)->create())->published()->create();
        Work::factory()->published()->create();

        $this->actingAs($user)->getJson('/api/v1/user/works')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$published->id, $draft->id]);
    }

    public function test_database_requires_published_works_to_have_a_published_chapter(): void
    {
        $work = Work::factory()->create();

        $this->expectException(QueryException::class);

        $work->forceFill(['published_at' => now()])->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function workPayload(User $user): array
    {
        return [
            'content_rules_version' => ContentRules::VERSION,
            'pseudonym_id' => $user->pseudonyms()->sole()->id,
            'title' => 'The Long Way Round',
            'tags' => [
                ['category' => 'rating', 'name' => 'Teen and Up'],
                ['category' => 'warning', 'name' => 'No Warnings Apply'],
            ],
        ];
    }
}
