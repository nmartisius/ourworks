<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WorkImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_author_can_upload_an_image_which_is_re_encoded_and_scaled_down(): void
    {
        $work = Work::factory()->create();

        $response = $this->upload($work, $work->pseudonym->user, UploadedFile::fake()->image('../../map.png', 2000, 1000))
            ->assertCreated()
            ->assertJsonPath('data.width', 1600)
            ->assertJsonPath('data.height', 800);

        $image = WorkImage::query()->sole();
        $this->assertMatchesRegularExpression('#^chapter-images/[0-9a-f-]{36}\.webp$#', $image->path);
        $this->assertSame(Storage::disk('public')->url($image->path), $response->json('data.url'));
        $this->assertSame('image/webp', getimagesizefromstring(Storage::disk('public')->get($image->path))['mime']);
    }

    public function test_guests_cannot_upload_images(): void
    {
        $work = Work::factory()->create();

        $this->postJson("/api/v1/works/{$work->id}/images", ['image' => UploadedFile::fake()->image('a.png', 100, 100)])
            ->assertUnauthorized();
    }

    public function test_user_cannot_upload_to_someone_elses_work_and_gets_404(): void
    {
        $work = Work::factory()->published()->create();

        $this->upload($work, User::factory()->create(), UploadedFile::fake()->image('a.png', 100, 100))->assertNotFound();

        $this->assertSame(0, WorkImage::query()->count());
    }

    public function test_non_images_are_rejected(): void
    {
        $work = Work::factory()->create();
        $fake = UploadedFile::fake()->createWithContent('image.png', '<?php system($_GET["c"]); ?>');

        $this->upload($work, $work->pseudonym->user, $fake)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');
    }

    public function test_a_work_can_have_at_most_200_images(): void
    {
        $work = Work::factory()->create();
        WorkImage::query()->insert(array_map(fn (int $i): array => [
            'work_id' => $work->id, 'path' => "chapter-images/{$i}.webp", 'width' => 1, 'height' => 1,
        ], range(1, 200)));

        $this->upload($work, $work->pseudonym->user, UploadedFile::fake()->image('a.png', 100, 100))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image' => 'A work can have at most 200 images.']);

        $this->assertCount(0, Storage::disk('public')->files('chapter-images'));
    }

    public function test_chapters_show_uploaded_images_but_turn_other_images_into_links(): void
    {
        $work = Work::factory()->create();
        $url = $this->upload($work, $work->pseudonym->user, UploadedFile::fake()->image('a.png', 100, 100))->json('data.url');

        $chapter = Chapter::factory()->for($work)->create(['body' => "![A map]({$url})\n\n![tracker](https://tracker.example/p.png)"]);

        $this->assertMatchesRegularExpression('#<img (?=[^>]*src="'.preg_quote($url, '#').'")(?=[^>]*alt="A map")(?=[^>]*loading="lazy")[^>]*/>#', $chapter->body_html);
        $this->assertStringNotContainsString('<img src="https://tracker.example', $chapter->body_html);
        $this->assertStringContainsString('href="https://tracker.example/p.png">tracker</a>', $chapter->body_html);
    }

    public function test_summaries_never_show_images(): void
    {
        $work = Work::factory()->create();
        $url = $this->upload($work, $work->pseudonym->user, UploadedFile::fake()->image('a.png', 100, 100))->json('data.url');

        $work->update(['summary' => "![A map]({$url})"]);

        $this->assertStringNotContainsString('<img', $work->summary_html);
    }

    public function test_headings_start_below_the_pages_own_title(): void
    {
        $chapter = Chapter::factory()->create(['body' => "# Part One\n\n## A scene\n\n###### Smallest"]);

        $this->assertStringContainsString('<h2>Part One</h2>', $chapter->body_html);
        $this->assertStringContainsString('<h3>A scene</h3>', $chapter->body_html);
        $this->assertStringContainsString('<h6>Smallest</h6>', $chapter->body_html);
    }

    public function test_deleting_a_work_deletes_its_images(): void
    {
        $work = Work::factory()->create();
        $author = $work->pseudonym->user;
        $this->upload($work, $author, UploadedFile::fake()->image('a.png', 100, 100));
        $path = WorkImage::query()->sole()->path;

        $this->actingAs($author)->deleteJson("/api/v1/works/{$work->id}")->assertNoContent();

        Storage::disk('public')->assertMissing($path);
        $this->assertSame(0, WorkImage::query()->count());
    }

    public function test_deleting_an_account_with_its_works_deletes_their_images(): void
    {
        $user = User::factory()->create();
        $work = Work::factory()->for($user->pseudonyms()->sole())->create();
        $this->upload($work, $user, UploadedFile::fake()->image('a.png', 100, 100));
        $path = WorkImage::query()->sole()->path;

        $this->actingAs($user)->deleteJson('/api/v1/user', ['password' => 'password', 'works' => 'delete'])->assertNoContent();

        Storage::disk('public')->assertMissing($path);
    }

    public function test_images_no_chapter_uses_are_pruned_after_a_day(): void
    {
        $work = Work::factory()->create();
        $author = $work->pseudonym->user;
        $used = $this->upload($work, $author, UploadedFile::fake()->image('used.png', 100, 100))->json('data.url');
        $this->upload($work, $author, UploadedFile::fake()->image('unused.png', 100, 100));
        $this->upload($work, $author, UploadedFile::fake()->image('fresh.png', 100, 100));
        Chapter::factory()->for($work)->create(['end_notes' => "Fan art: ![art]({$used})"]);
        [$usedImage, $unusedImage, $freshImage] = WorkImage::query()->orderBy('id')->get();
        WorkImage::query()->whereKey([$usedImage->id, $unusedImage->id])->update(['created_at' => now()->subDays(2)]);

        $this->artisan('model:prune', ['--model' => [WorkImage::class]])->assertSuccessful();

        $this->assertModelExists($usedImage);
        $this->assertModelMissing($unusedImage);
        $this->assertModelExists($freshImage);
        Storage::disk('public')->assertMissing($unusedImage->path);
        Storage::disk('public')->assertExists($usedImage->path);
    }

    private function upload(Work $work, User $user, UploadedFile $file): TestResponse
    {
        return $this->actingAs($user)->postJson("/api/v1/works/{$work->id}/images", ['image' => $file]);
    }
}
