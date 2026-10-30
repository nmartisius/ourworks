<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in the moderation log. Entries are only ever added.
 */
class ModerationAction extends Model
{
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Log something a moderator or admin did. The subject's label is kept so
     * the entry still reads well once the subject is renamed or deleted.
     *
     * @param  array<string, mixed>  $details
     */
    public static function record(User $actor, string $action, Model $subject, ?string $reason = null, array $details = []): self
    {
        $entry = new self;
        $entry->actor()->associate($actor);
        $entry->action = $action;
        $entry->subject_type = $subject->getMorphClass();
        $entry->subject_id = $subject->getKey();
        $entry->subject_label = self::labelFor($subject);
        $entry->reason = $reason;
        $entry->details = $details ?: null;
        $entry->save();

        return $entry;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    private static function labelFor(Model $subject): string
    {
        return match (true) {
            $subject instanceof Work => $subject->title,
            $subject instanceof Pseudonym => $subject->name,
            $subject instanceof Tag => $subject->category->value.': '.$subject->name,
            $subject instanceof User => $subject->email,
            $subject instanceof Report => 'Report #'.$subject->id,
            $subject instanceof Appeal => 'Appeal #'.$subject->id,
            default => class_basename($subject).' #'.$subject->getKey(),
        };
    }
}
