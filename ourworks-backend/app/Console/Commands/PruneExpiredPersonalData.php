<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('privacy:prune')]
#[Description('Delete expired sessions and cache entries, which hold IP addresses and emails')]
class PruneExpiredPersonalData extends Command
{
    /**
     * The database session and cache stores only clear expired rows now and
     * then, so this runs on a schedule to keep the privacy policy's promises:
     * sessions (IP address, browser) and rate-limit entries (IP addresses,
     * emails) are gone soon after they expire.
     */
    public function handle(): int
    {
        $sessions = 0;
        $cacheEntries = 0;

        if (config('session.driver') === 'database') {
            $sessions = DB::table(config('session.table', 'sessions'))
                ->where('last_activity', '<=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())
                ->delete();
        }

        if (config('cache.default') === 'database') {
            $cacheEntries = DB::table(config('cache.stores.database.table', 'cache'))
                ->where('expiration', '<=', now()->getTimestamp())
                ->delete();
        }

        $this->info("Deleted {$sessions} expired sessions and {$cacheEntries} expired cache entries.");

        return self::SUCCESS;
    }
}
