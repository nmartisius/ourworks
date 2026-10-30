<?php

namespace Tests\Feature\Moderation;

use App\Models\Chapter;
use App\Models\ModerationAction;
use App\Models\Report;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_report(): void
    {
        $work = Work::factory()->published()->create();

        $this->postJson('/api/v1/reports', ['subject_type' => 'work', 'subject_id' => $work->id, 'reason' => 'spam'])
            ->assertUnauthorized();
    }

    public function test_user_can_report_a_work_chapter_or_pseudonym(): void
    {
        $work = Work::factory()->published()->create();
        $reporter = User::factory()->create();

        foreach ([['work', $work->id], ['chapter', $work->chapters()->sole()->id], ['pseudonym', $work->pseudonym_id]] as [$type, $id]) {
            $this->actingAs($reporter)->postJson('/api/v1/reports', [
                'subject_type' => $type, 'subject_id' => $id, 'reason' => 'harassment', 'details' => 'Rude.',
            ])->assertCreated()->assertJsonPath('data.status', 'open');
        }

        $this->assertSame(3, Report::query()->open()->count());
    }

    public function test_drafts_cannot_be_reported(): void
    {
        $draft = Work::factory()->create();

        $this->actingAs(User::factory()->create())->postJson('/api/v1/reports', [
            'subject_type' => 'work', 'subject_id' => $draft->id, 'reason' => 'spam',
        ])->assertNotFound();
    }

    public function test_the_same_person_cannot_report_the_same_thing_twice_while_open(): void
    {
        $work = Work::factory()->published()->create();
        $reporter = User::factory()->create();
        $payload = ['subject_type' => 'work', 'subject_id' => $work->id, 'reason' => 'spam'];

        $this->actingAs($reporter)->postJson('/api/v1/reports', $payload)->assertCreated();
        $this->actingAs($reporter)->postJson('/api/v1/reports', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['subject_id' => 'You have already reported this.']);
        $this->actingAs(User::factory()->create())->postJson('/api/v1/reports', $payload)->assertCreated();
    }

    public function test_regular_users_cannot_see_the_report_queue(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/v1/moderation/reports')->assertForbidden();
    }

    public function test_moderators_see_open_reports_oldest_first_without_the_reporter(): void
    {
        $older = Report::factory()->create(['created_at' => now()->subDay()]);
        $newer = Report::factory()->create();
        Report::factory()->create(['status' => 'dismissed']);

        $this->actingAs(User::factory()->moderator()->create())->getJson('/api/v1/moderation/reports')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$older->id, $newer->id])
            ->assertJsonPath('data.0.subject.title', $older->subject->title)
            ->assertJsonMissingPath('data.0.reporter_id')
            ->assertJsonMissingPath('data.0.reporter');
    }

    public function test_chapter_reports_include_their_work(): void
    {
        $chapter = Work::factory()->published()->create()->chapters()->sole();
        Report::factory()->for($chapter, 'subject')->create();

        $this->actingAs(User::factory()->moderator()->create())->getJson('/api/v1/moderation/reports')
            ->assertJsonPath('data.0.subject_type', 'chapter')
            ->assertJsonPath('data.0.subject.work.id', $chapter->work_id);
    }

    public function test_moderator_can_resolve_or_dismiss_a_report_once_and_it_is_logged(): void
    {
        $report = Report::factory()->create();
        $moderator = User::factory()->moderator()->create();

        $this->actingAs($moderator)->putJson("/api/v1/moderation/reports/{$report->id}", ['status' => 'dismissed', 'note' => 'Within the rules.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'dismissed');
        $this->actingAs($moderator)->putJson("/api/v1/moderation/reports/{$report->id}", ['status' => 'resolved'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'already been handled']);

        $this->assertDatabaseHas('moderation_actions', ['action' => 'report.dismissed', 'subject_type' => 'report', 'subject_id' => $report->id, 'actor_id' => $moderator->id]);
        $this->assertSame(1, ModerationAction::query()->count());
    }

    public function test_reports_survive_their_subject_being_deleted(): void
    {
        $report = Report::factory()->create();
        Work::query()->whereKey($report->subject_id)->delete();
        Chapter::query()->delete();

        $this->actingAs(User::factory()->moderator()->create())->getJson('/api/v1/moderation/reports')
            ->assertOk()
            ->assertJsonPath('data.0.subject', null);
    }
}
