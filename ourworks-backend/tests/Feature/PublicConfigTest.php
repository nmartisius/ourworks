<?php

namespace Tests\Feature;

use Tests\TestCase;

class PublicConfigTest extends TestCase
{
    public function test_the_discord_invite_is_shared_only_when_set(): void
    {
        config(['services.discord.invite_url' => '']);
        $this->getJson('/api/v1/config')->assertOk()->assertJsonPath('data.discord_invite_url', null);

        config(['services.discord.invite_url' => 'https://discord.gg/ourworks']);
        $this->getJson('/api/v1/config')->assertJsonPath('data.discord_invite_url', 'https://discord.gg/ourworks');
    }
}
