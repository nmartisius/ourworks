<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarkdownPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_preview_markdown(): void
    {
        $this->postJson('/api/v1/markdown/preview', ['markdown' => 'Hi'])->assertUnauthorized();
    }

    public function test_preview_renders_and_sanitizes_like_a_saved_chapter(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/v1/markdown/preview', [
            'markdown' => "Some **bold** words\n\n<script>alert(1)</script>",
        ])
            ->assertOk()
            ->assertJsonPath('data.html', "<p>Some <strong>bold</strong> words</p>\n&lt;script&gt;alert(1)&lt;/script&gt;\n");
    }

    public function test_preview_counts_words_like_a_saved_chapter(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/v1/markdown/preview', ['markdown' => 'Some **bold** words'])
            ->assertOk()
            ->assertJsonPath('data.word_count', 3);
    }

    public function test_preview_of_empty_markdown_is_empty(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/v1/markdown/preview', ['markdown' => null])
            ->assertOk()
            ->assertJsonPath('data', ['html' => '', 'word_count' => 0]);
    }
}
