<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkCoverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_cover_is_cropped_to_a_centered_book_cover_ratio(): void
    {
        $work = Work::factory()->create();

        $this->actingAs($work->pseudonym->user)->postJson("/api/v1/works/{$work->id}/cover", [
            'cover' => UploadedFile::fake()->image('wide.png', 1000, 600),
        ])->assertOk();

        $info = getimagesizefromstring(Storage::disk('public')->get($work->fresh()->cover_path));
        $this->assertSame([400, 600], [$info[0], $info[1]]);
    }

    public function test_cover_is_scaled_down_to_800_by_1200_as_webp(): void
    {
        $work = Work::factory()->create();

        $this->actingAs($work->pseudonym->user)->postJson("/api/v1/works/{$work->id}/cover", [
            'cover' => UploadedFile::fake()->image('cover.png', 1600, 2400),
        ])->assertOk()->assertJsonPath('data.cover_url', Storage::disk('public')->url($work->fresh()->cover_path));

        $path = $work->fresh()->cover_path;
        $this->assertMatchesRegularExpression('#^covers/[0-9a-f-]{36}\.webp$#', $path);

        $info = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([800, 1200, 'image/webp'], [$info[0], $info[1], $info['mime']]);
    }

    public function test_replacing_a_cover_deletes_the_old_file(): void
    {
        $work = Work::factory()->create();
        $author = $work->pseudonym->user;
        $this->actingAs($author)->postJson("/api/v1/works/{$work->id}/cover", ['cover' => UploadedFile::fake()->image('a.png', 300, 400)]);
        $oldPath = $work->fresh()->cover_path;

        $this->actingAs($author)->postJson("/api/v1/works/{$work->id}/cover", ['cover' => UploadedFile::fake()->image('b.png', 300, 400)])->assertOk();

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($work->fresh()->cover_path);
    }

    public function test_user_can_remove_a_cover(): void
    {
        $work = Work::factory()->create();
        $author = $work->pseudonym->user;
        $this->actingAs($author)->postJson("/api/v1/works/{$work->id}/cover", ['cover' => UploadedFile::fake()->image('a.png', 300, 400)]);
        $path = $work->fresh()->cover_path;

        $this->actingAs($author)->deleteJson("/api/v1/works/{$work->id}/cover")
            ->assertOk()
            ->assertJsonPath('data.cover_url', null);

        Storage::disk('public')->assertMissing($path);
    }

    public function test_user_cannot_change_someone_elses_cover_and_gets_404(): void
    {
        $work = Work::factory()->published()->create();

        $this->actingAs(User::factory()->create())->postJson("/api/v1/works/{$work->id}/cover", ['cover' => UploadedFile::fake()->image('a.png', 300, 400)])
            ->assertNotFound();

        $this->assertNull($work->fresh()->cover_path);
    }

    public function test_deleting_a_work_deletes_its_cover(): void
    {
        $work = Work::factory()->create();
        $author = $work->pseudonym->user;
        $this->actingAs($author)->postJson("/api/v1/works/{$work->id}/cover", ['cover' => UploadedFile::fake()->image('a.png', 300, 400)]);
        $path = $work->fresh()->cover_path;

        $this->actingAs($author)->deleteJson("/api/v1/works/{$work->id}")->assertNoContent();

        Storage::disk('public')->assertMissing($path);
    }
}
