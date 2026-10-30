<?php

namespace App\Services;

use App\Models\Chapter;
use App\Models\EvidenceRecord;
use App\Models\ModerationAction;
use App\Models\Report;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkImage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EvidenceService
{
    /** Shown to the author of a work hidden by a lock; deliberately says nothing about evidence. */
    public const HIDDEN_REASON = 'This work is under review by moderators.';

    public function __construct(private ChapterImageService $images, private CoverService $covers) {}

    /**
     * Lock a work as evidence: hide it, freeze it, and snapshot the author's
     * account and the content. The author is not notified, so as not to tip
     * them off before authorities are involved.
     */
    public function lock(Work $work, User $moderator, string $reason, ?Report $report = null): EvidenceRecord
    {
        return DB::transaction(function () use ($work, $moderator, $reason, $report): EvidenceRecord {
            $work = $work->lockedForUpdate();

            if ($work->isLocked()) {
                throw ValidationException::withMessages(['reason' => 'This work is already locked as evidence.']);
            }

            if (! $work->isHidden()) {
                $work->hide(self::HIDDEN_REASON);
            }

            $work->forceFill(['locked_at' => now()])->save();

            $record = new EvidenceRecord;
            $record->work()->associate($work);
            $record->locker()->associate($moderator);
            $record->report_id = $report?->id;
            $record->reason = $reason;
            $record->author = $this->authorSnapshot($work);
            $record->content = $this->contentSnapshot($work);
            $record->save();

            ModerationAction::record($moderator, 'work.locked', $work, $reason, ['evidence_id' => $record->id]);

            return $record;
        });
    }

    /**
     * Release the lock, e.g. once the authorities have what they need. The
     * work stays hidden; the record is kept.
     */
    public function release(EvidenceRecord $record, User $admin, ?string $note): void
    {
        DB::transaction(function () use ($record, $admin, $note): void {
            if (! $record->isActive()) {
                throw ValidationException::withMessages(['note' => 'This lock has already been released.']);
            }

            $record->released_at = now();
            $record->releaser()->associate($admin);
            $record->release_note = $note;
            $record->save();

            if ($record->work !== null) {
                $record->work->forceFill(['locked_at' => null])->save();
                ModerationAction::record($admin, 'work.unlocked', $record->work, $note, ['evidence_id' => $record->id]);
            }
        });
    }

    /**
     * Who posted it: the account behind the pseudonym, as it is right now.
     *
     * @return array<string, mixed>
     */
    private function authorSnapshot(Work $work): array
    {
        $pseudonym = $work->pseudonym()->with('user.pseudonyms')->firstOrFail();
        $account = $pseudonym->user;
        $iso = fn (?Carbon $time): ?string => $time?->toIso8601String();

        return [
            'pseudonym' => ['id' => $pseudonym->id, 'name' => $pseudonym->name, 'created_at' => $iso($pseudonym->created_at)],
            'account' => [
                'id' => $account->id,
                'email' => $account->email,
                'is_orphan_account' => $account->isOrphanAccount(),
                'email_verified_at' => $iso($account->email_verified_at),
                'created_at' => $iso($account->created_at),
                'age_confirmed_at' => $iso($account->age_confirmed_at),
                'terms_accepted_at' => $iso($account->terms_accepted_at),
                'terms_version' => $account->terms_version,
                'content_rules_version' => $work->content_rules_version,
            ],
            'all_pseudonyms' => $account->pseudonyms->map(fn ($other): array => ['id' => $other->id, 'name' => $other->name])->all(),
            // Only sessions active right now: the site deliberately doesn't keep older IP addresses.
            'active_sessions' => config('session.driver') === 'database'
                ? DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $account->id)
                    ->get(['ip_address', 'user_agent', 'last_activity'])
                    ->map(fn (object $session): array => [
                        'ip_address' => $session->ip_address,
                        'user_agent' => $session->user_agent,
                        'last_activity' => Carbon::createFromTimestamp($session->last_activity)->toIso8601String(),
                    ])->all()
                : [],
        ];
    }

    /**
     * What it said: the work, every chapter (drafts included), its files and
     * the reports about it.
     *
     * @return array<string, mixed>
     */
    private function contentSnapshot(Work $work): array
    {
        $work->load(['tags', 'chapters' => fn ($query) => $query->orderBy('position')]);
        $iso = fn (?Carbon $time): ?string => $time?->toIso8601String();

        return [
            'work' => [
                'id' => $work->id,
                'title' => $work->title,
                'summary' => $work->summary,
                'language' => $work->language,
                'tags' => $work->tags->map(fn ($tag): string => $tag->category->value.': '.$tag->name)->all(),
                'published_at' => $iso($work->published_at),
                'created_at' => $iso($work->created_at),
                'updated_at' => $iso($work->updated_at),
                'cover_url' => $this->covers->url($work->cover_path),
            ],
            'chapters' => $work->chapters->map(fn (Chapter $chapter): array => [
                'id' => $chapter->id,
                'position' => $chapter->position,
                'title' => $chapter->title,
                'notes' => $chapter->notes,
                'body' => $chapter->body,
                'end_notes' => $chapter->end_notes,
                'published_at' => $iso($chapter->published_at),
                'created_at' => $iso($chapter->created_at),
                'updated_at' => $iso($chapter->updated_at),
            ])->all(),
            'image_urls' => WorkImage::query()->where('work_id', $work->id)->pluck('path')->map(fn (string $path): ?string => $this->images->url($path))->all(),
            'reports' => Report::query()
                ->where(fn ($query) => $query
                    ->where(fn ($query) => $query->where('subject_type', 'work')->where('subject_id', $work->id))
                    ->orWhere(fn ($query) => $query->where('subject_type', 'chapter')->whereIn('subject_id', $work->chapters->modelKeys())))
                ->get()
                ->map(fn (Report $report): array => [
                    'id' => $report->id,
                    'reason' => $report->reason->value,
                    'details' => $report->details,
                    'status' => $report->status->value,
                    'created_at' => $iso($report->created_at),
                ])->all(),
        ];
    }
}
