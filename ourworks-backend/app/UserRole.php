<?php

namespace App;

/**
 * What an account may do beyond writing and reading, from least to most.
 */
enum UserRole: string
{
    case User = 'user';

    /** Handles reports, hides works, suspends users and manages tags. */
    case Moderator = 'moderator';

    /** Everything a moderator does, plus managing accounts and roles. */
    case Admin = 'admin';

    public function canModerate(): bool
    {
        return $this !== self::User;
    }

    public function isAdmin(): bool
    {
        return $this === self::Admin;
    }

    /**
     * Whether someone with this role may act on (suspend, re-role) an account
     * with the other role: moderators handle users, admins handle moderators,
     * and nobody acts on admins.
     */
    public function outranks(self $other): bool
    {
        return match ($this) {
            self::Admin => $other !== self::Admin,
            self::Moderator => $other === self::User,
            self::User => false,
        };
    }
}
