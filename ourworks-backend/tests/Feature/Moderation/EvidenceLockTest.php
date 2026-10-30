<?php

namespace Tests\Feature\Moderation;

use App\Models\Chapter;
use App\Models\EvidenceRecord;
use App\Models\Pseudonym;
use App\Models\Report;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkImage;
use App\Services\EvidenceService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EvidenceLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_users_cannot_lock_works(): void
    {
        $work = Work::factory()->published()->create();

        $this->actingAs(User::factory()->create())->postJson("/api/v1/moderation/works/{$work->id}/lock", ['reason' => 'x'])
            ->assertForbidden();
    }

    public function test_locking_hides_the_work_quietly_and_preserves_the_author_and_content(): void
    {
        Notification::fake();
        config(['session.driver' => 'database']);
        $author = User::factory()->create(['email' => 'suspect@example.com']);
        $work = Work::factory()->for($author->pseudonyms()->sole())->published()->create();
        $draft = Chapter::factory()->for($work)->create(['body' => 'Unpublished but preserved.']);
        $report = Report::factory()->for($work, 'subject')->create(['details' => 'Looks illegal.']);
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $author->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => time()]);
        $moderator = User::factory()->moderator()->create();

        $this->actingAs($moderator)->postJson("/api/v1/moderation/works/{$work->id}/lock", ['reason' => 'Suspected CSAM', 'report_id' => $report->id])
            ->assertOk()
            ->assertJsonPath('data.locked', true)
            ->assertJsonPath('data.hidden_reason', 'This work is under review by moderators.');

        $record = EvidenceRecord::query()->sole();
        $this->assertSame('suspect@example.com', $record->author['account']['email']);
        $this->assertSame('203.0.113.9', $record->author['active_sessions'][0]['ip_address']);
        $this->assertContains('Unpublished but preserved.', array_column($record->content['chapters'], 'body'));
        $this->assertSame('Looks illegal.', $record->content['reports'][0]['details']);
        $this->assertSame($report->id, $record->report_id);
        Notification::assertNothingSent();
        $this->assertDatabaseHas('moderation_actions', ['action' => 'work.locked', 'subject_id' => $work->id]);
        $this->assertModelExists($draft);
    }

    public function test_author_cannot_change_or_delete_anything_in_a_locked_work(): void
    {
        Storage::fake('public');
        $work = $this->lockedWork();
        $chapter = $work->chapters()->sole();
        $author = $work->pseudonym->user;
        $message = 'This work is under review by moderators and can\'t be changed or deleted right now.';

        $this->actingAs($author)->putJson("/api/v1/works/{$work->id}", ['title' => 'Innocent'])->assertForbidden()->assertJsonPath('message', $message);
        $this->actingAs($author)->deleteJson("/api/v1/works/{$work->id}")->assertForbidden();
        $this->actingAs($author)->putJson("/api/v1/works/{$work->id}/chapters/{$chapter->id}", ['body' => 'Clean'])->assertForbidden();
        $this->actingAs($author)->deleteJson("/api/v1/works/{$work->id}/chapters/{$chapter->id}")->assertForbidden();
        $this->actingAs($author)->postJson("/api/v1/works/{$work->id}/chapters", ['body' => 'More'])->assertForbidden();
        $this->actingAs($author)->putJson("/api/v1/works/{$work->id}/chapter-order", ['chapter_ids' => [$chapter->id]])->assertForbidden();
        $this->actingAs($author)->deleteJson("/api/v1/works/{$work->id}/cover")->assertForbidden();
        $this->actingAs($author)->postJson("/api/v1/works/{$work->id}/images", ['image' => UploadedFile::fake()->image('a.png', 50, 50)])->assertForbidden();

        $this->assertNotSame('Innocent', $work->fresh()->title);
        $this->assertNotSame('Clean', $chapter->fresh()->body);
    }

    public function test_the_author_still_sees_the_work_as_under_review(): void
    {
        $work = $this->lockedWork();

        $this->actingAs($work->pseudonym->user)->getJson("/api/v1/works/{$work->id}")
            ->assertOk()
            ->assertJsonPath('data.locked', true);
    }

    public function test_deleting_the_account_keeps_locked_works_and_the_evidence(): void
    {
        $author = User::factory()->create(['email' => 'suspect@example.com']);
        $locked = $this->lockedWork($author->pseudonyms()->sole());
        $other = Work::factory()->for($author->pseudonyms()->sole())->create();

        $this->actingAs($author)->deleteJson('/api/v1/user', ['password' => 'password', 'works' => 'delete'])->assertNoContent();

        $this->assertModelMissing($other);
        $this->assertSame('orphan_account', $locked->fresh()->pseudonym->name);
        $this->assertSame('suspect@example.com', EvidenceRecord::query()->sole()->author['account']['email']);
    }

    public function test_deleting_the_pseudonym_keeps_locked_works(): void
    {
        $author = User::factory()->has(Pseudonym::factory()->count(2))->create();
        $locked = $this->lockedWork($author->pseudonyms->first());

        $this->actingAs($author)->deleteJson("/api/v1/user/pseudonyms/{$author->pseudonyms->first()->id}", ['works' => 'delete'])->assertNoContent();

        $this->assertModelExists($locked);
    }

    public function test_the_database_refuses_to_delete_a_locked_work_or_change_its_chapters(): void
    {
        $work = $this->lockedWork();

        try {
            DB::transaction(fn () => DB::table('chapters')->where('work_id', $work->id)->update(['body' => 'Tampered']));
            $this->fail('The chapter was changed.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('locked as evidence', $exception->getMessage());
        }

        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('works')->where('id', $work->id)->delete());
    }

    public function test_a_locked_work_cannot_be_restored_or_locked_twice(): void
    {
        $work = $this->lockedWork();
        $moderator = User::factory()->moderator()->create();

        $this->actingAs($moderator)->deleteJson("/api/v1/moderation/works/{$work->id}/hide")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['work' => 'release the lock first']);
        $this->actingAs($moderator)->postJson("/api/v1/moderation/works/{$work->id}/lock", ['reason' => 'Again'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason' => 'already locked']);
    }

    public function test_only_admins_can_see_evidence(): void
    {
        $this->lockedWork();
        $record = EvidenceRecord::query()->sole();

        $this->actingAs(User::factory()->moderator()->create())->getJson('/api/v1/admin/evidence')->assertForbidden();
        $this->actingAs(User::factory()->moderator()->create())->getJson("/api/v1/admin/evidence/{$record->id}")->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->getJson('/api/v1/admin/evidence')->assertOk()->assertJsonPath('data.0.id', $record->id);
        $this->actingAs($admin)->getJson("/api/v1/admin/evidence/{$record->id}")
            ->assertOk()
            ->assertJsonPath('data.author.account.email', $record->author['account']['email']);
    }

    public function test_admin_can_release_a_lock_after_which_the_work_stays_hidden_but_can_be_deleted(): void
    {
        $work = $this->lockedWork();
        $record = EvidenceRecord::query()->sole();

        $this->actingAs(User::factory()->admin()->create())->deleteJson("/api/v1/admin/evidence/{$record->id}/lock", ['note' => 'Handed to police, case 123.'])
            ->assertOk()
            ->assertJsonPath('data.release_note', 'Handed to police, case 123.');

        $this->assertFalse($work->fresh()->isLocked());
        $this->assertTrue($work->fresh()->isHidden());
        $this->assertDatabaseHas('moderation_actions', ['action' => 'work.unlocked', 'subject_id' => $work->id]);

        $this->actingAs($work->pseudonym->user)->deleteJson("/api/v1/works/{$work->id}")->assertNoContent();
        $this->assertNull($record->fresh()->work_id);
    }

    public function test_images_of_locked_works_are_never_pruned(): void
    {
        $work = $this->lockedWork();
        WorkImage::query()->insert(['work_id' => $work->id, 'path' => 'chapter-images/unused.webp', 'width' => 1, 'height' => 1, 'created_at' => now()->subWeek()]);

        $this->artisan('model:prune', ['--model' => [WorkImage::class]])->assertSuccessful();

        $this->assertDatabaseHas('work_images', ['path' => 'chapter-images/unused.webp']);
    }

    private function lockedWork(?Pseudonym $pseudonym = null): Work
    {
        $work = Work::factory()->when($pseudonym, fn ($factory) => $factory->for($pseudonym))->published()->create();
        app(EvidenceService::class)->lock($work, User::factory()->moderator()->create(), 'Suspected illegal content');

        return $work->fresh();
    }
}
