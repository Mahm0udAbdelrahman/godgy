<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The uptime endpoint the server monitor polls.
 */
class HealthCheckTest extends TestCase
{
    public function test_health_endpoint_is_up(): void
    {
        $this->get('/up')->assertOk();
    }
}
