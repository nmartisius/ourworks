<?php

namespace Tests\Feature;

use App\Models\Pseudonym;
use App\Models\User;
use App\Models\Work;
use App\Notifications\AccountDeleted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_delete_an_account(): void
    {
        $this->deleteJson('/api/v1/user', ['password' => 'password', 'works' => 'orphan'])->assertUnauthorized();
    }

    public function test_deletion_requires_the_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->deleteJson('/api/v1/user', ['password' => 'wrong-password', 'works' => 'orphan'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password' => 'password is incorrect']);

        $this->assertModelExists($user);
    }

    public function test_deletion_requires_an_explicit_choice_for_the_works(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->deleteJson('/api/v1/user', ['password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['works' => 'Choose whether to orphan or delete your works.']);

        $this->actingAs($user)->deleteJson('/api/v1/user', ['password' => 'password', 'works' => 'keep'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('works');

        $this->assertModelExists($user);
    }

    #[TestWith(['orphan'])]
    #[TestWith(['delete'])]
    public function test_user_can_delete_their_account(string $works): void
    {
        Notification::fake();
        Storage::fake('public');
        config(['session.driver' => 'database']); // As in production; the test environment uses "array".
        $user = User::factory()->create(['email' => 'leaving@example.com']);
        $this->actingAs($user)->postJson('/api/v1/user/avatar', ['avatar' => UploadedFile::fake()->image('a.png', 100, 100)]);
        $avatarPath = $user->fresh()->avatar_path;
        $pseudonym = $user->pseudonyms()->sole();
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($user)->fromFrontend()->deleteJson('/api/v1/user', ['password' => 'password', 'works' => $works])
            ->assertNoContent();

        $this->assertModelMissing($user);
        $this->assertSame(0, User::query()->where('email', 'leaving@example.com')->count());
        $this->assertModelMissing($pseudonym);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        Storage::disk('public')->assertMissing($avatarPath);
        $this->assertGuest('web');
        Notification::assertSentTo(
            new AnonymousNotifiable,
            AccountDeleted::class,
            fn ($notification, $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'leaving@example.com',
        );
    }

    public function test_deleted_users_pseudonym_names_are_held_from_everyone(): void
    {
        $user = User::factory()->create();
        $name = $user->pseudonyms()->sole()->name;

        $this->actingAs($user)->deleteJson('/api/v1/user', ['password' => 'password', 'works' => 'orphan'])->assertNoContent();

        $this->assertDatabaseHas('pseudonym_name_holds', ['user_id' => null]);
        $other = User::factory()->create();
        $this->actingAs($other)->postJson('/api/v1/user/pseudonyms', ['name' => $name])->assertUnprocessable();
    }

    public function test_orphaning_moves_works_from_every_pseudonym_to_the_orphan_account(): void
    {
        $user = User::factory()->has(Pseudonym::factory()->count(2))->create();
        [$first, $second] = $user->pseudonyms;
        $works = [Work::factory()->for($first)->published()->create(), Work::factory()->for($second)->create()];

        $this->actingAs($user)->deleteJson('/api/v1/user', ['password' => 'password', 'works' => 'orphan'])->assertNoContent();

        $orphanPseudonym = Pseudonym::query()->where('name', 'orphan_account')->sole();
        foreach ($works as $work) {
            $this->assertSame($orphanPseudonym->id, $work->fresh()->pseudonym_id);
        }
        $this->assertCount(1, $works[0]->chapters()->get());
    }

    public function test_deleting_works_removes_them_with_their_chapters_and_covers(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $work = Work::factory()->for($user->pseudonyms()->sole())->published()->create();
        $chapter = $work->chapters()->sole();
        $this->actingAs($user)->postJson("/api/v1/works/{$work->id}/cover", ['cover' => UploadedFile::fake()->image('c.png', 300, 400)]);
        $coverPath = $work->fresh()->cover_path;
        $someoneElses = Work::factory()->published()->create();

        $this->actingAs($user)->deleteJson('/api/v1/user', ['password' => 'password', 'works' => 'delete'])->assertNoContent();

        $this->assertModelMissing($work);
        $this->assertModelMissing($chapter);
        Storage::disk('public')->assertMissing($coverPath);
        $this->assertModelExists($someoneElses);
    }

    public function test_deleting_an_account_removes_its_email_from_the_moderation_log(): void
    {
        $user = User::factory()->create(['email' => 'leaving@example.com']);
        $this->actingAs(User::factory()->admin()->create())->putJson("/api/v1/admin/users/{$user->id}/role", ['role' => 'moderator']);

        $this->actingAs($user)->deleteJson('/api/v1/user', ['password' => 'password', 'works' => 'orphan'])->assertNoContent();

        $this->assertDatabaseMissing('moderation_actions', ['subject_label' => 'leaving@example.com']);
        $this->assertDatabaseHas('moderation_actions', ['action' => 'account.role_changed', 'subject_label' => 'Deleted account']);
    }

    public function test_orphan_account_exists_and_cannot_be_signed_into(): void
    {
        $orphan = User::query()->where('email', User::ORPHAN_ACCOUNT_EMAIL)->sole();

        $this->assertSame(['orphan_account'], $orphan->pseudonyms()->pluck('name')->all());
        $this->assertSame(Pseudonym::query()->where('name', 'orphan_account')->sole()->user_id, $orphan->id);

        $this->fromFrontend()->postJson('/api/v1/auth/login', ['email' => User::ORPHAN_ACCOUNT_EMAIL, 'password' => 'password'])
            ->assertUnprocessable();
    }

    public function test_orphan_account_cannot_be_deleted(): void
    {
        $orphan = User::query()->where('email', User::ORPHAN_ACCOUNT_EMAIL)->sole();
        $orphan->forceFill(['password' => 'known-test-password'])->save();

        $this->actingAs($orphan)->deleteJson('/api/v1/user', ['password' => 'known-test-password', 'works' => 'delete'])
            ->assertForbidden();

        $this->assertModelExists($orphan);
    }
}
