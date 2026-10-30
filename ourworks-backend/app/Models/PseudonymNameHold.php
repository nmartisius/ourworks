<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class PseudonymNameHold extends Model
{
    use MassPrunable;

    public const DAYS = 30;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Reserve a name skeleton for the given user (or for nobody) for the hold period.
     */
    public static function place(string $nameSkeleton, ?int $userId): void
    {
        self::query()->upsert(
            [[
                'name_skeleton' => $nameSkeleton,
                'user_id' => $userId,
                'expires_at' => now()->addDays(self::DAYS),
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            uniqueBy: ['name_skeleton'],
            update: ['user_id', 'expires_at', 'updated_at'],
        );
    }

    /**
     * Holds that are still in force.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('expires_at', '>', now());
    }

    /**
     * Expired holds are cleared by the scheduled model:prune command.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<=', now());
    }
}
