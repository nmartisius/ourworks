<?php

namespace App\Models;

use Closure;
use Database\Factories\PseudonymFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

#[Fillable(['name'])]
class Pseudonym extends Model
{
    /** @use HasFactory<PseudonymFactory> */
    use HasFactory;

    public const MAX_PER_USER = 5;

    public const RENAME_COOLDOWN_DAYS = 7;

    /**
     * Letters and digits, optionally joined by single "_" or "-" separators.
     * Mirrors the pseudonyms_name_format database constraint.
     */
    private const NAME_FORMAT = '/^(?=.{3,30}$)[A-Za-z0-9]+(?:[_-][A-Za-z0-9]+)*$/D';

    /**
     * Names nobody may take, or anything that looks like them.
     *
     * @var list<string>
     */
    public const RESERVED_NAMES = [
        'admin', 'administrator', 'anonymous', 'api', 'deleted', 'help', 'mod',
        'moderator', 'null', 'official', 'orphan', 'orphan_account', 'ourworks',
        'root', 'security', 'staff', 'support', 'system', 'undefined',
    ];

    /**
     * Terms that may not appear anywhere in a name, e.g. "OurWorks_Team".
     *
     * @var list<string>
     */
    public const PROTECTED_TERMS = ['ourworks', 'moderator', 'official'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'renamed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Taking a name back clears the hold the user placed on it.
        static::saved(function (self $pseudonym): void {
            if ($pseudonym->wasRecentlyCreated || $pseudonym->wasChanged('name')) {
                PseudonymNameHold::query()
                    ->where('name_skeleton', self::skeletonsOf($pseudonym->name)[0])
                    ->where('user_id', $pseudonym->user_id)
                    ->delete();
            }
        });
    }

    /**
     * Compute look-alike skeletons with the database's pseudonym_skeleton(),
     * the single definition used by the unique index and triggers.
     *
     * @return list<string>
     */
    public static function skeletonsOf(string ...$names): array
    {
        $placeholders = implode(', ', array_fill(0, count($names), '?'));

        return array_map(
            fn (object $row): string => $row->skeleton,
            DB::select(
                "SELECT pseudonym_skeleton(name) AS skeleton FROM unnest(ARRAY[{$placeholders}]::text[]) WITH ORDINALITY AS t(name, position) ORDER BY position",
                $names,
            ),
        );
    }

    /**
     * Validation rules for a pseudonym name.
     *
     * @param  User|null  $owner  The user who will hold the name; they may reclaim names they released.
     * @param  self|null  $ignore  The pseudonym being renamed.
     * @return list<mixed>
     */
    public static function nameRules(?User $owner = null, ?self $ignore = null): array
    {
        return [
            'bail',
            'required',
            'string',
            function (string $attribute, string $value, Closure $fail): void {
                if (! preg_match(self::NAME_FORMAT, $value)) {
                    $fail('Names must be 3–30 characters: letters and numbers, optionally joined by single "_" or "-".');
                }
            },
            function (string $attribute, string $value, Closure $fail) use ($owner, $ignore): void {
                $skeletons = self::skeletonsOf($value, ...self::RESERVED_NAMES, ...self::PROTECTED_TERMS);
                $skeleton = array_shift($skeletons);
                $reserved = array_splice($skeletons, 0, count(self::RESERVED_NAMES));

                $isReserved = in_array($skeleton, $reserved, true)
                    || collect($skeletons)->contains(fn (string $term): bool => str_contains($skeleton, $term));

                if ($isReserved) {
                    $fail('This name is reserved.');

                    return;
                }

                $taken = self::query()
                    ->where('name_skeleton', $skeleton)
                    ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->getKey()))
                    ->exists();

                $held = PseudonymNameHold::query()
                    ->active()
                    ->where('name_skeleton', $skeleton)
                    ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $owner?->getKey() ?? 0))
                    ->exists();

                if ($taken || $held) {
                    $fail('This name is taken or too similar to an existing name.');
                }
            },
        ];
    }

    /**
     * Hold this pseudonym's current name so nobody else can take it for a while.
     */
    public function releaseName(?int $holderId): void
    {
        PseudonymNameHold::place($this->name_skeleton, $holderId);
    }

    /**
     * When the name may next be changed, or null if it may be changed now.
     */
    public function renamableAt(): ?Carbon
    {
        $renamableAt = $this->renamed_at?->copy()->addDays(self::RENAME_COOLDOWN_DAYS);

        return $renamableAt?->isFuture() ? $renamableAt : null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Work, $this>
     */
    public function works(): HasMany
    {
        return $this->hasMany(Work::class);
    }
}
