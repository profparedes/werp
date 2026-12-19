<?php

namespace Tests\Feature;

use DateTimeImmutable;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_returns_ok_payload(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJson([
                'status' => 'ok',
                'app' => 'werp-api',
            ])
            ->assertJsonStructure(['status', 'app', 'timestamp']);

        $this->assertNotFalse(DateTimeImmutable::createFromFormat(DATE_ATOM, $response->json('timestamp')));
    }
}
