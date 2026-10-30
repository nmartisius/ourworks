<?php

namespace Tests\Feature\Moderation;

use App\Models\Tag;
use App\Models\User;
use App\Models\Work;
use App\Notifications\WorkHidden;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WorkModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_users_cannot_hide_works(): void
    {
        $work = Work::factory()->published()->create();

        $this->actingAs(User::factory()->create())->postJson("/api/v1/moderation/works/{$work->id}/hide", ['reason' => 'No.'])
            ->assertForbidden();
    }

    public function test_moderator_can_hide_a_work_which_disappears_for_readers_and_notifies_the_author(): void
    {
        Notification::fake();
        $tag = Tag::factory()->create();
        $work = Work::factory()->published()->withTags([$tag])->create();
        $moderator = User::factory()->moderator()->create();

        $this->actingAs($moderator)->postJson("/api/v1/moderation/works/{$work->id}/hide", ['reason' => 'Missing warnings.'])
            ->assertOk()
            ->assertJsonPath('data.hidden_reason', 'Missing warnings.');

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/works/{$work->id}")->assertNotFound();
        $this->getJson("/api/v1/works/{$work->id}/chapters/{$work->chapters()->sole()->id}")->assertNotFound();
        $this->getJson('/api/v1/works')->assertJsonCount(0, 'data');
        $this->assertSame(0, $tag->fresh()->work_count);
        Notification::assertSentTo($work->pseudonym->user, WorkHidden::class);
        $this->assertDatabaseHas('moderation_actions', ['action' => 'work.hidden', 'subject_id' => $work->id, 'reason' => 'Missing warnings.']);
    }

    public function test_author_still_sees_a_hidden_work_with_the_reason_and_can_edit_it(): void
    {
        Notification::fake();
        $work = Work::factory()->published()->create();
        $work->hide('Spam.');
        $author = $work->pseudonym->user;

        $this->actingAs($author)->getJson("/api/v1/works/{$work->id}")
            ->assertOk()
            ->assertJsonPath('data.hidden_reason', 'Spam.');
        $this->actingAs($author)->putJson("/api/v1/works/{$work->id}", ['title' => 'Fixed'])->assertOk();
        $this->actingAs(User::factory()->create())->getJson("/api/v1/works/{$work->id}")->assertNotFound();
    }

    public function test_moderators_can_see_hidden_works_but_not_drafts(): void
    {
        $hidden = Work::factory()->published()->create();
        $hidden->hide('Spam.');
        $draft = Work::factory()->create();
        $moderator = User::factory()->moderator()->create();

        $this->actingAs($moderator)->getJson("/api/v1/works/{$hidden->id}")->assertOk()->assertJsonPath('data.can_moderate', true);
        $this->actingAs($moderator)->getJson("/api/v1/works/{$draft->id}")->assertNotFound();
        $this->actingAs($moderator)->postJson("/api/v1/moderation/works/{$draft->id}/hide", ['reason' => 'x'])->assertNotFound();
    }

    public function test_moderator_can_restore_a_hidden_work(): void
    {
        $tag = Tag::factory()->create();
        $work = Work::factory()->published()->withTags([$tag])->create();
        $work->hide('Spam.');

        $this->actingAs(User::factory()->moderator()->create())->deleteJson("/api/v1/moderation/works/{$work->id}/hide")
            ->assertOk()
            ->assertJsonPath('data.hidden_at', null);

        $this->getJson("/api/v1/works/{$work->id}")->assertOk();
        $this->assertSame(1, $tag->fresh()->work_count);
        $this->assertDatabaseHas('moderation_actions', ['action' => 'work.restored', 'subject_id' => $work->id]);
    }

    public function test_hiding_requires_a_reason_and_cannot_hide_twice(): void
    {
        $work = Work::factory()->published()->create();
        $moderator = User::factory()->moderator()->create();

        $this->actingAs($moderator)->postJson("/api/v1/moderation/works/{$work->id}/hide", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
        $work->hide('Spam.');
        $this->actingAs($moderator)->postJson("/api/v1/moderation/works/{$work->id}/hide", ['reason' => 'Again'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason' => 'already hidden']);
    }
}
