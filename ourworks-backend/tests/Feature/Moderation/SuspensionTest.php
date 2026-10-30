<?php

namespace Tests\Feature\Moderation;

use App\Models\Pseudonym;
use App\Models\User;
use App\Models\Work;
use App\Notifications\AccountSuspended;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SuspensionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_moderator_can_suspend_an_account_through_a_pseudonym(): void
    {
        $user = User::factory()->create();
        $pseudonym = $user->pseudonyms()->sole();

        $this->actingAs(User::factory()->moderator()->create())->postJson("/api/v1/moderation/pseudonyms/{$pseudonym->id}/suspension", [
            'reason' => 'Spamming comments.',
            'until' => now()->addWeek()->toIso8601String(),
        ])
            ->assertOk()
            ->assertJsonPath('data.suspension.reason', 'Spamming comments.')
            ->assertJsonMissingPath('data.email');

        $this->assertTrue($user->fresh()->isSuspended());
        Notification::assertSentTo($user, AccountSuspended::class);
        $this->assertDatabaseHas('moderation_actions', ['action' => 'account.suspended', 'subject_type' => 'pseudonym', 'subject_id' => $pseudonym->id]);
    }

    public function test_suspended_users_can_read_and_delete_but_not_create_or_change(): void
    {
        $user = User::factory()->create();
        $user->suspend($user->pseudonyms()->sole(), null, 'Spam.');
        $work = Work::factory()->for($user->pseudonyms()->sole())->create();

        $this->actingAs($user)->getJson('/api/v1/user')->assertOk()->assertJsonPath('data.suspension.reason', 'Spam.');
        $this->actingAs($user)->postJson('/api/v1/works', ['title' => 'New'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account is suspended: Spam.');
        $this->actingAs($user)->putJson("/api/v1/works/{$work->id}", ['title' => 'Changed'])->assertForbidden();
        $this->actingAs($user)->deleteJson("/api/v1/works/{$work->id}")->assertNoContent();
    }

    public function test_suspensions_end_on_their_own(): void
    {
        $user = User::factory()->create();
        $user->suspend($user->pseudonyms()->sole(), now()->addHour(), 'Cool off.');

        $this->travel(2)->hours();

        $this->assertFalse($user->fresh()->isSuspended());
    }

    public function test_moderators_only_see_and_lift_a_suspension_through_the_pseudonym_used(): void
    {
        $user = User::factory()->has(Pseudonym::factory()->count(2))->create();
        [$used, $other] = $user->pseudonyms;
        $user->suspend($used, null, 'Spam.');
        $moderator = User::factory()->moderator()->create();

        $this->actingAs($moderator)->getJson("/api/v1/moderation/pseudonyms/{$other->id}")->assertJsonPath('data.suspension', null);
        $this->actingAs($moderator)->deleteJson("/api/v1/moderation/pseudonyms/{$other->id}/suspension")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pseudonym' => 'is not suspended']);
        $this->actingAs(User::factory()->admin()->create())->getJson("/api/v1/moderation/pseudonyms/{$other->id}")
            ->assertJsonPath('data.suspension.reason', 'Spam.');

        $this->actingAs($moderator)->deleteJson("/api/v1/moderation/pseudonyms/{$used->id}/suspension")
            ->assertOk()
            ->assertJsonPath('data.suspension', null);
        $this->assertFalse($user->fresh()->isSuspended());
    }

    public function test_moderators_cannot_suspend_staff_or_themselves(): void
    {
        $moderator = User::factory()->moderator()->create();

        foreach ([User::factory()->moderator()->create(), User::factory()->admin()->create(), $moderator] as $target) {
            $this->actingAs($moderator)->postJson("/api/v1/moderation/pseudonyms/{$target->pseudonyms()->sole()->id}/suspension", ['reason' => 'x'])
                ->assertForbidden();
        }
    }

    public function test_admins_can_suspend_moderators(): void
    {
        $target = User::factory()->moderator()->create();

        $this->actingAs(User::factory()->admin()->create())->postJson("/api/v1/moderation/pseudonyms/{$target->pseudonyms()->sole()->id}/suspension", ['reason' => 'x'])
            ->assertOk();
    }

    public function test_pseudonym_search_finds_by_name_prefix_without_revealing_accounts(): void
    {
        $match = Pseudonym::factory()->create(['name' => 'InkWell']);
        Pseudonym::factory()->create(['name' => 'Quill']);

        $this->actingAs(User::factory()->moderator()->create())->getJson('/api/v1/moderation/pseudonyms?q=ink')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$match->id])
            ->assertJsonMissingPath('data.0.user_id');
    }
}
