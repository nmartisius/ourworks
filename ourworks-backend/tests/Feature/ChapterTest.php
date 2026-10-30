<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\User;
use App\Models\Work;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ChapterTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_add_chapters_which_are_appended_in_order(): void
    {
        $work = Work::factory()->create();
        $author = $work->pseudonym->user;

        $this->actingAs($author)->postJson("/api/v1/works/{$work->id}/chapters", [
            'title' => 'Beginnings',
            'notes' => 'Thanks for **reading**!',
            'body' => 'It was a dark and stormy night.',
            'end_notes' => 'More soon.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.position', 1)
            ->assertJsonPath('data.notes_html', "<p>Thanks for <strong>reading</strong>!</p>\n")
            ->assertJsonPath('data.body', 'It was a dark and stormy night.')
            ->assertJsonPath('data.word_count', 7)
            ->assertJsonPath('data.published_at', null);

        $this->actingAs($author)->postJson("/api/v1/works/{$work->id}/chapters", ['body' => 'Second.'])
            ->assertCreated()
            ->assertJsonPath('data.position', 2);
    }

    public function test_chapter_body_is_required(): void
    {
        $work = Work::factory()->create();

        $this->actingAs($work->pseudonym->user)->postJson("/api/v1/works/{$work->id}/chapters", ['title' => 'Empty'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
    }

    public function test_chapter_markdown_is_rendered_safely(): void
    {
        $work = Work::factory()->create();

        $html = $this->actingAs($work->pseudonym->user)->postJson("/api/v1/works/{$work->id}/chapters", ['body' => implode("\n\n", [
            '<script>alert(1)</script>',
            '[click](javascript:alert(1))',
            '![a tracking pixel](https://tracker.example/pixel.png)',
            '[elsewhere](https://example.org)',
            "line one\nline two",
        ])])->assertCreated()->json('data.body_html');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('<a rel="nofollow noopener noreferrer" href="https://tracker.example/pixel.png">a tracking pixel</a>', $html);
        $this->assertStringContainsString('<a rel="nofollow noopener noreferrer" href="https://example.org">elsewhere</a>', $html);
        $this->assertStringContainsString("line one<br />\nline two", $html);
    }

    public function test_work_counts_include_published_chapters_only(): void
    {
        $work = Work::factory()->create();
        Chapter::factory()->for($work)->published()->create(['body' => 'one two three']);
        Chapter::factory()->for($work)->create(['body' => 'draft words here and more']);

        $this->assertSame(3, $work->fresh()->word_count);
        $this->assertSame(1, $work->fresh()->chapter_count);
    }

    public function test_editing_a_published_chapter_updates_the_work_word_count(): void
    {
        $work = Work::factory()->published()->create();
        $chapter = $work->chapters()->sole();

        $this->actingAs($work->pseudonym->user)->putJson("/api/v1/works/{$work->id}/chapters/{$chapter->id}", ['body' => 'Just four words here.'])
            ->assertOk()
            ->assertJsonPath('data.word_count', 4);

        $this->assertSame(4, $work->fresh()->word_count);
    }

    public function test_readers_see_published_chapters_only_and_no_markdown_sources(): void
    {
        $work = Work::factory()->published()->create();
        $published = $work->chapters()->sole();
        $draft = Chapter::factory()->for($work)->create();

        $this->getJson("/api/v1/works/{$work->id}")->assertJsonPath('data.chapters.*.id', [$published->id]);
        $this->getJson("/api/v1/works/{$work->id}/chapters/{$draft->id}")->assertNotFound();
        $this->getJson("/api/v1/works/{$work->id}/chapters/{$published->id}")
            ->assertOk()
            ->assertJsonPath('data.body_html', $published->body_html)
            ->assertJsonMissingPath('data.body');

        $this->actingAs($work->pseudonym->user)->getJson("/api/v1/works/{$work->id}")
            ->assertJsonPath('data.chapters.*.id', [$published->id, $draft->id]);
    }

    public function test_chapters_of_a_draft_work_are_hidden_from_readers(): void
    {
        $work = Work::factory()->create();
        $chapter = Chapter::factory()->for($work)->published()->create();

        $this->getJson("/api/v1/works/{$work->id}/chapters/{$chapter->id}")->assertNotFound();
    }

    public function test_chapter_navigation_skips_chapters_the_reader_cannot_see(): void
    {
        $work = Work::factory()->published()->create();
        $first = $work->chapters()->sole();
        Chapter::factory()->for($work)->create();
        $third = Chapter::factory()->for($work)->published()->create();

        $this->getJson("/api/v1/works/{$work->id}/chapters/{$third->id}")
            ->assertOk()
            ->assertJsonPath('navigation', ['number' => 2, 'total' => 2, 'previous_id' => $first->id, 'next_id' => null]);
    }

    public function test_chapter_of_another_work_returns_404(): void
    {
        $work = Work::factory()->published()->create();
        $otherChapter = Work::factory()->published()->create()->chapters()->sole();

        $this->getJson("/api/v1/works/{$work->id}/chapters/{$otherChapter->id}")->assertNotFound();
        $this->actingAs($work->pseudonym->user)->putJson("/api/v1/works/{$work->id}/chapters/{$otherChapter->id}", ['body' => 'Hijacked'])
            ->assertNotFound();
    }

    public function test_user_cannot_edit_someone_elses_chapter_and_gets_404(): void
    {
        $work = Work::factory()->published()->create();
        $chapter = $work->chapters()->sole();

        $this->actingAs(User::factory()->create())->putJson("/api/v1/works/{$work->id}/chapters/{$chapter->id}", ['body' => 'Hijacked'])
            ->assertNotFound();
        $this->actingAs(User::factory()->create())->postJson("/api/v1/works/{$work->id}/chapters", ['body' => 'Hijacked'])
            ->assertNotFound();

        $this->assertNotSame('Hijacked', $chapter->fresh()->body);
    }

    public function test_last_published_chapter_of_a_published_work_cannot_be_unpublished_or_deleted(): void
    {
        $work = Work::factory()->published()->create();
        $chapter = $work->chapters()->sole();
        $author = $work->pseudonym->user;
        $message = 'A published work needs at least one published chapter. Unpublish the work first.';

        $this->actingAs($author)->putJson("/api/v1/works/{$work->id}/chapters/{$chapter->id}", ['published' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['chapter' => $message]);
        $this->actingAs($author)->deleteJson("/api/v1/works/{$work->id}/chapters/{$chapter->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['chapter' => $message]);

        $this->assertTrue($chapter->fresh()->isPublished());
    }

    public function test_deleting_a_chapter_moves_later_chapters_up(): void
    {
        $work = Work::factory()->create();
        [$first, $second, $third] = Chapter::factory()->for($work)->count(3)->create();

        $this->actingAs($work->pseudonym->user)->deleteJson("/api/v1/works/{$work->id}/chapters/{$first->id}")->assertNoContent();

        $this->assertModelMissing($first);
        $this->assertSame([1, 2], [$second->fresh()->position, $third->fresh()->position]);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE'); // Positions are only checked at commit.
    }

    public function test_chapters_can_be_reordered_without_touching_their_text(): void
    {
        $work = Work::factory()->create();
        [$first, $second, $third] = Chapter::factory()->for($work)->count(3)->create();

        $this->actingAs($work->pseudonym->user)->putJson("/api/v1/works/{$work->id}/chapter-order", [
            'chapter_ids' => [$third->id, $first->id, $second->id],
        ])
            ->assertOk()
            ->assertJsonPath('data.*.id', [$third->id, $first->id, $second->id])
            ->assertJsonPath('data.*.position', [1, 2, 3]);

        $this->assertSame($first->body_html, $first->fresh()->body_html);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE'); // Positions are only checked at commit.
    }

    public function test_reorder_must_list_every_chapter_exactly_once(): void
    {
        $work = Work::factory()->create();
        [$first, $second] = Chapter::factory()->for($work)->count(2)->create();
        $foreign = Chapter::factory()->create();

        $this->actingAs($work->pseudonym->user)->putJson("/api/v1/works/{$work->id}/chapter-order", ['chapter_ids' => [$first->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['chapter_ids' => 'List every chapter of this work exactly once.']);
        $this->actingAs($work->pseudonym->user)->putJson("/api/v1/works/{$work->id}/chapter-order", ['chapter_ids' => [$first->id, $foreign->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['chapter_ids' => 'List every chapter of this work exactly once.']);

        $this->assertSame([1, 2], [$first->fresh()->position, $second->fresh()->position]);
    }

    public function test_database_enforces_unique_chapter_positions(): void
    {
        $work = Work::factory()->create();
        Chapter::factory()->for($work)->create(['position' => 1]);
        Chapter::factory()->for($work)->create(['position' => 1]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('chapters_work_position_unique');

        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }
}
