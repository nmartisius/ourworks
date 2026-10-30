<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PruneExpiredPersonalDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_sessions_and_cache_entries_are_deleted_and_live_ones_kept(): void
    {
        config(['session.driver' => 'database', 'cache.default' => 'database']);
        $expired = now()->subMinutes(config('session.lifetime') + 1)->getTimestamp();
        DB::table('sessions')->insert([
            ['id' => 'old', 'ip_address' => '203.0.113.1', 'payload' => '', 'last_activity' => $expired],
            ['id' => 'live', 'ip_address' => '203.0.113.2', 'payload' => '', 'last_activity' => now()->getTimestamp()],
        ]);
        DB::table('cache')->insert([
            ['key' => 'login:someone@example.com|203.0.113.1', 'value' => '1', 'expiration' => now()->subMinute()->getTimestamp()],
            ['key' => 'login:other@example.com|203.0.113.2', 'value' => '1', 'expiration' => now()->addMinute()->getTimestamp()],
        ]);

        $this->artisan('privacy:prune')->assertSuccessful();

        $this->assertSame(['live'], DB::table('sessions')->pluck('id')->all());
        $this->assertSame(['login:other@example.com|203.0.113.2'], DB::table('cache')->pluck('key')->all());
    }
}
