<?php

namespace App\Models;

use App\Services\MarkdownService;
use App\TagCategory;
use Database\Factories\WorkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable(['title', 'summary', 'language', 'expected_chapters'])]
class Work extends Model
{
    /** @use HasFactory<WorkFactory> */
    use HasFactory;

    public const TITLE_MAX = 200;

    public const SUMMARY_MAX = 2500;

    /**
     * Mirrors the column defaults, so a newly created work serializes them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'language' => 'en',
        'word_count' => 0,
        'chapter_count' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expected_chapters' => 'integer',
            'word_count' => 'integer',
            'chapter_count' => 'integer',
            'published_at' => 'datetime',
            'content_updated_at' => 'datetime',
            'hidden_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $work): void {
            if ($work->isDirty('summary')) {
                $work->summary_html = app(MarkdownService::class)->toHtml($work->summary);
            }
        });

        // Tag popularity counts published works only.
        static::saved(function (self $work): void {
            if ($work->wasChanged('published_at')) {
                Tag::refreshWorkCounts($work->tags()->pluck('tags.id')->all());
            }
        });

        // The tag links are removed by cascade, so note the tags beforehand.
        static::deleting(function (self $work): void {
            $work->loadMissing('tags');
        });

        static::deleted(function (self $work): void {
            if ($work->isVisible()) {
                Tag::refreshWorkCounts($work->tags->modelKeys());
            }
        });
    }

    /**
     * @return BelongsTo<Pseudonym, $this>
     */
    public function pseudonym(): BelongsTo
    {
        return $this->belongsTo(Pseudonym::class);
    }

    /**
     * @return HasMany<Chapter, $this>
     */
    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class);
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    /**
     * Works anyone may find: published, and not hidden by a moderator.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNotNull('published_at')->whereNull('hidden_at');
    }

    /**
     * Works without an adult rating, for readers who may not see those.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithoutAdultContent(Builder $query): void
    {
        $query->whereDoesntHave('tags', fn (Builder $query) => $query->where('adult', true));
    }

    /**
     * Whether the work's rating (Mature, Explicit or Not Rated) is for adults only.
     */
    public function isAdult(): bool
    {
        return $this->relationLoaded('tags')
            ? $this->tags->contains('adult', true)
            : $this->tags()->where('adult', true)->exists();
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /**
     * Whether moderators locked it as evidence (EvidenceService), freezing it.
     */
    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function isVisible(): bool
    {
        return $this->isPublished() && ! $this->isHidden();
    }

    /**
     * Take the work down, e.g. after a report. Its tags stop counting it.
     */
    public function hide(string $reason): void
    {
        $this->forceFill(['hidden_at' => now(), 'hidden_reason' => $reason])->save();
        Tag::refreshWorkCounts($this->tags()->pluck('tags.id')->all());
    }

    public function restore(): void
    {
        $this->forceFill(['hidden_at' => null, 'hidden_reason' => null])->save();
        Tag::refreshWorkCounts($this->tags()->pluck('tags.id')->all());
    }

    public function isComplete(): bool
    {
        return $this->expected_chapters !== null && $this->chapter_count >= $this->expected_chapters;
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $this->pseudonym->user_id === $user->id;
    }

    /**
     * Re-read the work with its row locked, so concurrent changes to it and
     * its chapters are applied one at a time. Call inside a transaction.
     */
    public function lockedForUpdate(): self
    {
        return self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * Recount the published chapters' words, and when the work last got new content.
     */
    public function refreshStats(): void
    {
        DB::update(<<<'SQL'
            UPDATE works SET
                word_count = stats.word_count,
                chapter_count = stats.chapter_count,
                content_updated_at = GREATEST(works.published_at, stats.last_published_at)
            FROM (
                SELECT coalesce(sum(word_count), 0) AS word_count, count(*) AS chapter_count, max(published_at) AS last_published_at
                FROM chapters
                WHERE work_id = ? AND published_at IS NOT NULL
            ) AS stats
            WHERE works.id = ?
            SQL, [$this->id, $this->id]);

        $this->refresh();
    }

    /**
     * Replace the work's tags, creating any open-category tags that don't
     * exist yet. Preset tags are only ever looked up, never created, and a
     * synonym is swapped for the tag it was merged into.
     *
     * @param  list<array{category: string, name: string}>  $tags
     */
    public function syncTags(array $tags): void
    {
        $tags = collect($tags)->unique(fn (array $tag): string => $tag['category'].':'.mb_strtolower($tag['name']));
        $newTags = $tags->reject(fn (array $tag): bool => TagCategory::from($tag['category'])->isPreset());

        if ($newTags->isNotEmpty()) {
            Tag::query()->insertOrIgnore($newTags->map(fn (array $tag): array => [
                'category' => $tag['category'],
                'name' => $tag['name'],
                'created_at' => now(),
                'updated_at' => now(),
            ])->values()->all());
        }

        $tagIds = $tags->isEmpty() ? [] : Tag::query()
            ->where(function (Builder $query) use ($tags): void {
                foreach ($tags as $tag) {
                    $query->orWhere(fn (Builder $query) => $query
                        ->where('category', $tag['category'])
                        ->whereRaw('name_normalized = lower(?)', [$tag['name']]));
                }
            })
            ->get(['id', 'canonical_id'])
            ->map(fn (Tag $tag): int => $tag->canonical_id ?? $tag->id)
            ->unique()
            ->values()
            ->all();

        $changes = $this->tags()->sync($tagIds);

        if ($this->isVisible()) {
            Tag::refreshWorkCounts([...$changes['attached'], ...$changes['detached']]);
        }
    }
}
