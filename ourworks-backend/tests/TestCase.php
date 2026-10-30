<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Send requests the way the SPA does, so Sanctum starts a session for them.
     */
    protected function fromFrontend(): static
    {
        return $this->withHeader('Origin', config('app.frontend_url'));
    }
}
