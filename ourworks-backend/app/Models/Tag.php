<?php

namespace App\Models;

use App\TagCategory;
use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable(['category', 'name'])]
class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory, MassPrunable;

    /** The most tags a work may have outside the preset categories. */
    public const MAX_PER_WORK = 75;

    public const NAME_MAX = 100;

    /** How many published works an open tag needs before it is suggested to others. */
    public const OFFICIAL_THRESHOLD = 10;

    /** The warning that says none apply, so it can't be combined with others. */
    public const NO_WARNINGS = 'No Warnings Apply';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => TagCategory::class,
            'work_count' => 'integer',
            'official_override' => 'boolean',
            'adult' => 'boolean',
        ];
    }

    /**
     * Collapse whitespace so equivalent names compare equal and match the
     * tags_name_format database constraint.
     */
    public static function normalizeName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /**
     * Recount how many visible (published, not hidden) works use each tag, or
     * every tag when no IDs are given.
     *
     * @param  list<int>|null  $tagIds
     */
    public static function refreshWorkCounts(?array $tagIds = null): void
    {
        if ($tagIds === []) {
            return;
        }

        DB::table('tags')
            ->when($tagIds !== null, fn ($query) => $query->whereIn('id', array_unique($tagIds)))
            ->update(['work_count' => DB::raw(<<<'SQL'
                (SELECT count(*) FROM tag_work
                    JOIN works ON works.id = tag_work.work_id
                    WHERE tag_work.tag_id = tags.id AND works.published_at IS NOT NULL AND works.hidden_at IS NULL)
                SQL)]);
    }

    /**
     * @return BelongsToMany<Work, $this>
     */
    public function works(): BelongsToMany
    {
        return $this->belongsToMany(Work::class);
    }

    /**
     * The tag this one was merged into, if it is a synonym.
     *
     * @return BelongsTo<self, $this>
     */
    public function canonical(): BelongsTo
    {
        return $this->belongsTo(self::class, 'canonical_id');
    }

    /**
     * Tags merged into this one.
     *
     * @return HasMany<self, $this>
     */
    public function synonyms(): HasMany
    {
        return $this->hasMany(self::class, 'canonical_id');
    }

    /**
     * Tags suggested while typing: every preset, open tags used by enough
     * works, and tags moderators made official, but never synonyms or tags
     * moderators excluded.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOfficial(Builder $query): void
    {
        $query->whereNull('canonical_id')
            ->where(fn (Builder $query) => $query
                ->whereIn('category', TagCategory::presetValues())
                ->orWhere('official_override', true)
                ->orWhere(fn (Builder $query) => $query
                    ->whereNull('official_override')
                    ->where('work_count', '>=', self::OFFICIAL_THRESHOLD)));
    }

    public function isOfficial(): bool
    {
        if ($this->canonical_id !== null) {
            return false;
        }

        if ($this->category->isPreset()) {
            return true;
        }

        return $this->official_override ?? $this->work_count >= self::OFFICIAL_THRESHOLD;
    }

    public function isSynonym(): bool
    {
        return $this->canonical_id !== null;
    }

    /**
     * Open tags that no work uses any more, cleared by the scheduled model:prune
     * command. Synonyms, the tags they point to, and tags a moderator set
     * official status on are kept, since someone decided they matter. The
     * grace period keeps a tag that was just created from being removed
     * before the work using it is saved.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->whereNotIn('category', TagCategory::presetValues())
            ->whereNull('canonical_id')
            ->whereNull('official_override')
            ->whereDoesntHave('works')
            ->whereNotExists(fn ($query) => $query->from('tags as synonyms')->whereColumn('synonyms.canonical_id', 'tags.id'))
            ->where('created_at', '<', now()->subDay());
    }
}
