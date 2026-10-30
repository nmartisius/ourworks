<?php

namespace Tests\Feature;

use App\Models\Pseudonym;
use App\Models\PseudonymNameHold;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PseudonymNameHoldTest extends TestCase
{
    use RefreshDatabase;

    private function rename(User $user, Pseudonym $pseudonym, string $name): TestResponse
    {
        return $this->actingAs($user)->patchJson("/api/v1/user/pseudonyms/{$pseudonym->id}", ['name' => $name]);
    }

    public function test_renaming_starts_a_seven_day_cooldown(): void
    {
        $user = User::factory()->create();
        $pseudonym = $user->pseudonyms()->sole();

        $this->rename($user, $pseudonym, 'FirstRename')->assertOk()->assertJsonPath('data.renamable_at', fn ($value) => $value !== null);

        $this->rename($user, $pseudonym, 'SecondRename')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'You can rename this pseudonym again after']);

        $this->assertSame('FirstRename', $pseudonym->fresh()->name);
    }

    public function test_pseudonym_can_be_renamed_again_once_the_cooldown_has_passed(): void
    {
        $user = User::factory()->create();
        $pseudonym = $user->pseudonyms()->sole();
        $pseudonym->forceFill(['renamed_at' => now()->subDays(Pseudonym::RENAME_COOLDOWN_DAYS)->subMinute()])->save();

        $this->rename($user, $pseudonym, 'Renamed')->assertOk();
    }

    public function test_renamed_away_name_is_held_from_other_users(): void
    {
        $owner = User::factory()->create();
        $pseudonym = Pseudonym::factory()->for($owner)->create(['name' => 'Inkwell']);
        $this->rename($owner, $pseudonym, 'NewName')->assertOk();

        $other = User::factory()->create();
        $this->actingAs($other)->postJson('/api/v1/user/pseudonyms', ['name' => 'Ink_we11'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name' => 'too similar to an existing name']);

        $hold = PseudonymNameHold::sole();
        $this->assertSame($owner->id, $hold->user_id);
        $this->assertTrue($hold->expires_at->between(now()->addDays(30)->subMinute(), now()->addDays(30)->addMinute()));
    }

    public function test_owner_can_reclaim_a_name_they_released(): void
    {
        $owner = User::factory()->create();
        $pseudonym = Pseudonym::factory()->for($owner)->create(['name' => 'Inkwell']);
        $this->rename($owner, $pseudonym, 'NewName')->assertOk();

        $this->actingAs($owner)->postJson('/api/v1/user/pseudonyms', ['name' => 'Inkwell'])->assertCreated();

        $this->assertDatabaseCount('pseudonym_name_holds', 0);
    }

    public function test_deleted_pseudonyms_name_is_held(): void
    {
        $owner = User::factory()->create();
        $pseudonym = Pseudonym::factory()->for($owner)->create(['name' => 'Inkwell']);
        $this->actingAs($owner)->deleteJson("/api/v1/user/pseudonyms/{$pseudonym->id}")->assertNoContent();

        $other = User::factory()->create();
        $this->actingAs($other)->postJson('/api/v1/user/pseudonyms', ['name' => 'Inkwell'])->assertUnprocessable();
    }

    public function test_name_becomes_available_once_the_hold_expires(): void
    {
        PseudonymNameHold::place('lnkwell', User::factory()->create()->id);
        PseudonymNameHold::query()->update(['expires_at' => now()->subMinute()]);

        $other = User::factory()->create();
        $this->actingAs($other)->postJson('/api/v1/user/pseudonyms', ['name' => 'Inkwell'])->assertCreated();
    }

    public function test_database_enforces_holds(): void
    {
        PseudonymNameHold::place('lnkwell', User::factory()->create()->id);

        $this->expectException(UniqueConstraintViolationException::class);

        Pseudonym::factory()->create(['name' => 'Inkwell']);
    }

    public function test_expired_holds_are_pruned(): void
    {
        PseudonymNameHold::place('expired', null);
        PseudonymNameHold::query()->update(['expires_at' => now()->subMinute()]);
        PseudonymNameHold::place('active', null);

        $this->artisan('model:prune', ['--model' => [PseudonymNameHold::class]])->assertSuccessful();

        $this->assertSame(['active'], PseudonymNameHold::pluck('name_skeleton')->all());
    }
}
