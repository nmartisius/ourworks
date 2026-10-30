<?php

namespace Tests\Feature;

use App\Models\Pseudonym;
use App\Models\Tag;
use App\Models\User;
use App\Models\Work;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PseudonymTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_list_pseudonyms(): void
    {
        $this->getJson('/api/v1/user/pseudonyms')->assertUnauthorized();
    }

    public function test_index_lists_only_the_users_own_pseudonyms_without_owner_ids(): void
    {
        $user = User::factory()->create();
        $theirs = Pseudonym::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/user/pseudonyms')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $user->pseudonyms()->sole()->id)
            ->assertJsonMissing(['id' => $theirs->id])
            ->assertJsonMissingPath('data.0.user_id');
    }

    public function test_user_can_add_a_pseudonym(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/user/pseudonyms', ['name' => 'Night_Owl'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Night_Owl');

        $this->assertContains('Night_Owl', $user->pseudonyms()->pluck('name')->all());
    }

    public function test_user_cannot_exceed_five_pseudonyms(): void
    {
        $user = User::factory()->has(Pseudonym::factory()->count(5))->create();

        $this->actingAs($user)->postJson('/api/v1/user/pseudonyms', ['name' => 'SixthName'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'at most 5 pseudonyms']);

        $this->assertSame(5, $user->pseudonyms()->count());
    }

    public function test_database_enforces_the_pseudonym_limit(): void
    {
        $user = User::factory()->has(Pseudonym::factory()->count(5))->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('may not have more than 5 pseudonyms');

        Pseudonym::factory()->for($user)->create();
    }

    public function test_database_enforces_case_insensitive_name_uniqueness(): void
    {
        Pseudonym::factory()->create(['name' => 'Inkwell']);

        $this->expectException(QueryException::class);

        Pseudonym::factory()->create(['name' => 'inkWELL']);
    }

    public function test_database_rejects_malformed_names(): void
    {
        $this->expectException(QueryException::class);

        Pseudonym::factory()->create(['name' => '<b>bold</b>']);
    }

    public function test_changing_only_case_or_separators_does_not_start_the_cooldown(): void
    {
        $user = User::factory()->create();
        $pseudonym = Pseudonym::factory()->for($user)->create(['name' => 'inkwell']);

        $this->actingAs($user)->patchJson("/api/v1/user/pseudonyms/{$pseudonym->id}", ['name' => 'Ink_Well'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Ink_Well')
            ->assertJsonPath('data.renamable_at', null);

        $this->assertNull($pseudonym->fresh()->renamed_at);
        $this->assertDatabaseCount('pseudonym_name_holds', 0);
    }

    public function test_rename_cannot_take_another_users_name(): void
    {
        $user = User::factory()->create();
        $pseudonym = Pseudonym::factory()->for($user)->create();
        Pseudonym::factory()->create(['name' => 'Taken']);

        $this->actingAs($user)->patchJson("/api/v1/user/pseudonyms/{$pseudonym->id}", ['name' => 'taken'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'too similar to an existing name']);
    }

    public function test_user_cannot_rename_someone_elses_pseudonym(): void
    {
        $user = User::factory()->create();
        $theirs = Pseudonym::factory()->create(['name' => 'Original']);

        $this->actingAs($user)->patchJson("/api/v1/user/pseudonyms/{$theirs->id}", ['name' => 'Hijacked'])
            ->assertNotFound();

        $this->assertSame('Original', $theirs->fresh()->name);
    }

    public function test_user_can_delete_a_pseudonym(): void
    {
        $user = User::factory()->has(Pseudonym::factory()->count(2))->create();
        $pseudonym = $user->pseudonyms()->first();

        $this->actingAs($user)->deleteJson("/api/v1/user/pseudonyms/{$pseudonym->id}")->assertNoContent();

        $this->assertModelMissing($pseudonym);
    }

    public function test_deleting_a_pseudonym_with_works_requires_a_choice_for_the_works(): void
    {
        $user = User::factory()->has(Pseudonym::factory()->count(2))->create();
        $pseudonym = $user->pseudonyms()->first();
        Work::factory()->for($pseudonym)->create();

        $this->actingAs($user)->deleteJson("/api/v1/user/pseudonyms/{$pseudonym->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['works' => 'This pseudonym has works. Choose whether to orphan or delete them.']);
        $this->actingAs($user)->deleteJson("/api/v1/user/pseudonyms/{$pseudonym->id}", ['works' => 'keep'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('works');

        $this->assertModelExists($pseudonym);
    }

    public function test_deleting_a_pseudonym_can_orphan_its_works(): void
    {
        $user = User::factory()->has(Pseudonym::factory()->count(2))->create();
        $pseudonym = $user->pseudonyms()->first();
        $work = Work::factory()->for($pseudonym)->published()->create();

        $this->actingAs($user)->deleteJson("/api/v1/user/pseudonyms/{$pseudonym->id}", ['works' => 'orphan'])->assertNoContent();

        $this->assertModelMissing($pseudonym);
        $this->assertSame('orphan_account', $work->fresh()->pseudonym->name);
    }

    public function test_deleting_a_pseudonym_can_delete_its_works_only(): void
    {
        Storage::fake('public');
        $user = User::factory()->has(Pseudonym::factory()->count(2))->create();
        [$pseudonym, $kept] = $user->pseudonyms;
        $tag = Tag::factory()->create();
        $work = Work::factory()->for($pseudonym)->published()->withTags([$tag])->create();
        $keptWork = Work::factory()->for($kept)->create();
        $this->actingAs($user)->postJson("/api/v1/works/{$work->id}/cover", ['cover' => UploadedFile::fake()->image('c.png', 300, 400)]);
        $coverPath = $work->fresh()->cover_path;

        $this->actingAs($user)->deleteJson("/api/v1/user/pseudonyms/{$pseudonym->id}", ['works' => 'delete'])->assertNoContent();

        $this->assertModelMissing($pseudonym);
        $this->assertModelMissing($work);
        $this->assertModelExists($keptWork);
        Storage::disk('public')->assertMissing($coverPath);
        $this->assertSame(0, $tag->fresh()->work_count);
    }

    public function test_index_includes_each_pseudonyms_work_count(): void
    {
        $user = User::factory()->create();
        Work::factory()->count(2)->for($user->pseudonyms()->sole())->create();

        $this->actingAs($user)->getJson('/api/v1/user/pseudonyms')->assertJsonPath('data.0.work_count', 2);
    }

    public function test_user_cannot_delete_their_last_pseudonym(): void
    {
        $user = User::factory()->create();
        $pseudonym = $user->pseudonyms()->sole();

        $this->actingAs($user)->deleteJson("/api/v1/user/pseudonyms/{$pseudonym->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pseudonym' => 'at least one pseudonym']);

        $this->assertModelExists($pseudonym);
    }

    public function test_user_cannot_delete_someone_elses_pseudonym(): void
    {
        $user = User::factory()->create();
        $theirs = Pseudonym::factory()->create();

        $this->actingAs($user)->deleteJson("/api/v1/user/pseudonyms/{$theirs->id}")->assertNotFound();

        $this->assertModelExists($theirs);
    }

    public function test_database_requires_every_user_to_have_a_pseudonym(): void
    {
        DB::table('users')->insert(['email' => 'nameless@example.com', 'password' => 'hash']);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Every account must have at least one pseudonym');

        // The check is deferred to commit; force it now, inside the test transaction.
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_database_refuses_to_delete_a_users_last_pseudonym(): void
    {
        $user = User::factory()->create();
        DB::table('pseudonyms')->where('user_id', $user->id)->delete();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Every account must have at least one pseudonym');

        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }
}
