<?php

namespace Tests\Feature;

use App\Models\Pseudonym;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_avatar_is_re_encoded_as_a_square_webp_under_a_random_name(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/user/avatar', [
            'avatar' => UploadedFile::fake()->image('../../me.jpg', 1200, 800),
        ])->assertOk();

        $path = $user->fresh()->avatar_path;
        $this->assertMatchesRegularExpression('#^avatars/[0-9a-f-]{36}\.webp$#', $path);
        Storage::disk('public')->assertExists($path);

        $info = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([512, 512, 'image/webp'], [$info[0], $info[1], $info['mime']]);
    }

    public function test_replacing_an_avatar_deletes_the_old_file(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/v1/user/avatar', ['avatar' => UploadedFile::fake()->image('a.png', 200, 200)]);
        $oldPath = $user->fresh()->avatar_path;

        $this->actingAs($user)->postJson('/api/v1/user/avatar', ['avatar' => UploadedFile::fake()->image('b.png', 200, 200)])->assertOk();

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($user->fresh()->avatar_path);
    }

    public function test_svg_uploads_are_rejected(): void
    {
        $user = User::factory()->create();
        $svg = UploadedFile::fake()->createWithContent('avatar.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->actingAs($user)->postJson('/api/v1/user/avatar', ['avatar' => $svg])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
    }

    public function test_script_disguised_as_an_image_is_rejected(): void
    {
        $user = User::factory()->create();
        $fake = UploadedFile::fake()->createWithContent('avatar.png', '<?php system($_GET["c"]); ?>');

        $this->actingAs($user)->postJson('/api/v1/user/avatar', ['avatar' => $fake])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');
    }

    public function test_oversized_dimensions_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/user/avatar', ['avatar' => UploadedFile::fake()->image('huge.png', 3000, 3000)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['avatar' => 'invalid image dimensions']);
    }

    public function test_user_can_remove_their_avatar(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/v1/user/avatar', ['avatar' => UploadedFile::fake()->image('a.png', 200, 200)]);
        $path = $user->fresh()->avatar_path;

        $this->actingAs($user)->deleteJson('/api/v1/user/avatar')->assertOk()->assertJsonPath('data.avatar_url', null);

        Storage::disk('public')->assertMissing($path);
    }

    public function test_user_can_set_their_pseudonyms_avatar(): void
    {
        $user = User::factory()->create();
        $pseudonym = Pseudonym::factory()->for($user)->create();

        $this->actingAs($user)->postJson("/api/v1/user/pseudonyms/{$pseudonym->id}/avatar", [
            'avatar' => UploadedFile::fake()->image('a.png', 200, 200),
        ])->assertOk();

        Storage::disk('public')->assertExists($pseudonym->fresh()->avatar_path);
    }

    public function test_user_cannot_set_someone_elses_pseudonym_avatar(): void
    {
        $user = User::factory()->create();
        $theirs = Pseudonym::factory()->create();

        $this->actingAs($user)->postJson("/api/v1/user/pseudonyms/{$theirs->id}/avatar", [
            'avatar' => UploadedFile::fake()->image('a.png', 200, 200),
        ])->assertNotFound();

        $this->assertNull($theirs->fresh()->avatar_path);
    }
}
