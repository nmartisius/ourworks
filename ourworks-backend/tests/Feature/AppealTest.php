<?php

namespace Tests\Feature;

use App\Models\Appeal;
use App\Models\Pseudonym;
use App\Models\User;
use App\Models\Work;
use App\Notifications\AppealDecided;
use App\Services\EvidenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AppealTest extends TestCase
{
    use RefreshDatabase;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->moderator = User::factory()->moderator()->create();
    }

    public function test_author_can_appeal_a_hidden_work_once(): void
    {
        $work = $this->hiddenWork();
        $author = $work->pseudonym->user;

        $this->actingAs($author)->postJson('/api/v1/appeals', ['subject_type' => 'work', 'work_id' => $work->id, 'message' => 'The warnings were right.'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.original_reason', 'Missing warnings.');
        $this->actingAs($author)->postJson('/api/v1/appeals', ['subject_type' => 'work', 'work_id' => $work->id, 'message' => 'Again.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message' => 'already appealed']);

        $this->actingAs($author)->getJson('/api/v1/user/appeals')->assertJsonCount(1, 'data');
    }

    public function test_visible_works_and_other_peoples_works_cannot_be_appealed(): void
    {
        $visible = Work::factory()->published()->create();
        $hidden = $this->hiddenWork();

        $this->actingAs($visible->pseudonym->user)->postJson('/api/v1/appeals', ['subject_type' => 'work', 'work_id' => $visible->id, 'message' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['work_id' => 'not hidden']);
        $this->actingAs(User::factory()->create())->postJson('/api/v1/appeals', ['subject_type' => 'work', 'work_id' => $hidden->id, 'message' => 'x'])
            ->assertNotFound();
    }

    public function test_works_locked_as_evidence_cannot_be_appealed_here(): void
    {
        $work = Work::factory()->published()->create();
        app(EvidenceService::class)->lock($work, $this->moderator, 'Suspected illegal content');

        $this->actingAs($work->pseudonym->user)->postJson('/api/v1/appeals', ['subject_type' => 'work', 'work_id' => $work->id, 'message' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['work_id' => 'can\'t be appealed here']);
    }

    public function test_granting_a_work_appeal_restores_the_work_and_tells_the_author(): void
    {
        $work = $this->hiddenWork();
        $appeal = $this->appealWork($work);
        $other = User::factory()->moderator()->create();

        $this->actingAs($other)->putJson("/api/v1/moderation/appeals/{$appeal->id}", ['decision' => 'granted', 'note' => 'The warnings were fine.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'granted');

        $this->assertFalse($work->fresh()->isHidden());
        Notification::assertSentTo($work->pseudonym->user, AppealDecided::class);
        $this->assertDatabaseHas('moderation_actions', ['action' => 'appeal.granted', 'subject_id' => $appeal->id]);
        $this->assertDatabaseHas('moderation_actions', ['action' => 'work.restored', 'subject_id' => $work->id, 'reason' => 'Appeal granted.']);
    }

    public function test_upholding_keeps_the_work_hidden_and_requires_a_reason(): void
    {
        $work = $this->hiddenWork();
        $appeal = $this->appealWork($work);
        $other = User::factory()->moderator()->create();

        $this->actingAs($other)->putJson("/api/v1/moderation/appeals/{$appeal->id}", ['decision' => 'upheld'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['note' => 'Explain the decision']);
        $this->actingAs($other)->putJson("/api/v1/moderation/appeals/{$appeal->id}", ['decision' => 'upheld', 'note' => 'Chapter 3 still lacks a warning.'])
            ->assertOk();

        $this->assertTrue($work->fresh()->isHidden());
        Notification::assertSentTo($work->pseudonym->user, AppealDecided::class);
    }

    public function test_the_moderator_who_made_the_decision_cannot_decide_its_appeal_but_an_admin_can(): void
    {
        $appeal = $this->appealWork($this->hiddenWork());

        $this->actingAs($this->moderator)->getJson('/api/v1/moderation/appeals')->assertJsonPath('data.0.can_decide', false);
        $this->actingAs($this->moderator)->putJson("/api/v1/moderation/appeals/{$appeal->id}", ['decision' => 'granted', 'note' => 'x'])
            ->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->putJson("/api/v1/moderation/appeals/{$appeal->id}", ['decision' => 'upheld', 'note' => 'x'])
            ->assertOk();
    }

    public function test_an_appeal_can_only_be_decided_once(): void
    {
        $appeal = $this->appealWork($this->hiddenWork());
        $other = User::factory()->moderator()->create();

        $this->actingAs($other)->putJson("/api/v1/moderation/appeals/{$appeal->id}", ['decision' => 'upheld', 'note' => 'x'])->assertOk();
        $this->actingAs($other)->putJson("/api/v1/moderation/appeals/{$appeal->id}", ['decision' => 'granted', 'note' => 'y'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['decision' => 'already been decided']);
    }

    public function test_hiding_a_work_again_is_a_new_decision_that_can_be_appealed(): void
    {
        $work = $this->hiddenWork();
        $this->appealWork($work);
        $work->restore();
        $this->travel(1)->minute();
        $work->hide('Spam this time.');

        $this->actingAs($work->pseudonym->user)->postJson('/api/v1/appeals', ['subject_type' => 'work', 'work_id' => $work->id, 'message' => 'Not spam.'])
            ->assertCreated()
            ->assertJsonPath('data.original_reason', 'Spam this time.');
    }

    public function test_suspended_users_can_appeal_and_granting_lifts_the_suspension(): void
    {
        $user = User::factory()->has(Pseudonym::factory()->count(2))->create(['email' => 'private@example.com']);
        $via = $user->pseudonyms->first();
        $this->actingAs($this->moderator)->postJson("/api/v1/moderation/pseudonyms/{$via->id}/suspension", ['reason' => 'Spam.'])->assertOk();

        $appealId = $this->actingAs($user->fresh())->postJson('/api/v1/appeals', ['subject_type' => 'suspension', 'message' => 'It was a mistake.'])
            ->assertCreated()
            ->json('data.id');

        $other = User::factory()->moderator()->create();
        $this->actingAs($other)->getJson('/api/v1/moderation/appeals')
            ->assertJsonPath('data.0.pseudonym.name', $via->name)
            ->assertDontSee('private@example.com')
            ->assertDontSee($user->pseudonyms->last()->name);
        $this->actingAs($other)->putJson("/api/v1/moderation/appeals/{$appealId}", ['decision' => 'granted', 'note' => 'Agreed.'])->assertOk();

        $this->assertFalse($user->fresh()->isSuspended());
    }

    public function test_users_who_are_not_suspended_cannot_appeal_a_suspension(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/v1/appeals', ['subject_type' => 'suspension', 'message' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['subject_type' => 'not suspended']);
    }

    public function test_regular_users_cannot_see_the_appeal_queue(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/v1/moderation/appeals')->assertForbidden();
    }

    private function hiddenWork(): Work
    {
        $work = Work::factory()->published()->create();
        $this->actingAs($this->moderator)->postJson("/api/v1/moderation/works/{$work->id}/hide", ['reason' => 'Missing warnings.'])->assertOk();

        return $work->fresh();
    }

    private function appealWork(Work $work): Appeal
    {
        $id = $this->actingAs($work->pseudonym->user)
            ->postJson('/api/v1/appeals', ['subject_type' => 'work', 'work_id' => $work->id, 'message' => 'Please reconsider.'])
            ->assertCreated()
            ->json('data.id');

        return Appeal::query()->findOrFail($id);
    }
}
