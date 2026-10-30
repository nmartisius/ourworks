<?php

namespace App\Models;

use App\AppealStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An appeal against a hidden work or a suspension, decided by a moderator
 * other than the one who made the original decision.
 */
class Appeal extends Model
{
    public const MESSAGE_MAX = 2000;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AppealStatus::class,
            'decision_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * Mirrors the column default, so a new appeal is open before it is saved.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The appealed work, for work appeals.
     *
     * @return BelongsTo<Work, $this>
     */
    public function work(): BelongsTo
    {
        return $this->belongsTo(Work::class, 'subject_id');
    }

    /**
     * The pseudonym a suspension was applied through, for suspension appeals.
     *
     * @return BelongsTo<Pseudonym, $this>
     */
    public function pseudonym(): BelongsTo
    {
        return $this->belongsTo(Pseudonym::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function originalActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'original_actor_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', AppealStatus::Open);
    }

    public function isAboutWork(): bool
    {
        return $this->subject_type === 'work';
    }

    /**
     * Whether this moderator may decide it: anyone but the moderator who made
     * the original decision, though admins may always.
     */
    public function canBeDecidedBy(User $moderator): bool
    {
        return $moderator->role->isAdmin() || $this->original_actor_id !== $moderator->id;
    }
}
