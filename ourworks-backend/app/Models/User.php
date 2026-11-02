<?php

namespace App\Models;

use App\Theme;
use App\UserRole;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The system account that deleted users' works are reassigned to.
     */
    public const ORPHAN_ACCOUNT_EMAIL = 'orphan_account@ourworks.invalid';

    /**
     * The youngest age at which people may sign up, confirmed at registration.
     */
    public const MINIMUM_AGE = 16;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'suspended_at' => 'datetime',
            'suspended_until' => 'datetime',
            'adult_confirmed_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_recovery_codes' => 'array',
            'two_factor_last_step' => 'integer',
            'age_confirmed_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'theme' => Theme::class,
        ];
    }

    /**
     * Store emails lowercased so lookups and uniqueness are case-insensitive.
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => Str::lower(trim($value)),
        );
    }

    /**
     * @return HasMany<Pseudonym, $this>
     */
    public function pseudonyms(): HasMany
    {
        return $this->hasMany(Pseudonym::class);
    }

    /**
     * Mirrors the column default, so a new account has a role before it is saved.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'user',
    ];

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null && ($this->suspended_until === null || $this->suspended_until->isFuture());
    }

    /**
     * Suspend the account, replacing any current suspension. Null "until" means until lifted.
     */
    public function suspend(Pseudonym $via, ?CarbonInterface $until, string $reason): void
    {
        $this->forceFill([
            'suspended_at' => now(),
            'suspended_until' => $until,
            'suspension_reason' => $reason,
            'suspended_via_pseudonym_id' => $via->id,
        ])->save();
    }

    public function liftSuspension(): void
    {
        $this->forceFill([
            'suspended_at' => null,
            'suspended_until' => null,
            'suspension_reason' => null,
            'suspended_via_pseudonym_id' => null,
        ])->save();
    }

    public function isOrphanAccount(): bool
    {
        return $this->email === self::ORPHAN_ACCOUNT_EMAIL;
    }

    /**
     * Invalidate any "remember me" cookies issued before a credential change.
     */
    public function rotateRememberToken(): void
    {
        $this->setRememberToken(Str::random(60));
    }
}
