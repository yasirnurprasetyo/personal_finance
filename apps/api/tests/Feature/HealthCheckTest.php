<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_endpoint_returns_application_status(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'app',
                'environment',
                'timezone',
                'locale',
                'timestamp',
                'database' => [
                    'connection',
                    'connected',
                ],
            ])
            ->assertJson([
                'status' => 'ok',
                'timezone' => 'Asia/Jakarta',
                'locale' => 'id',
                'database' => [
                    'connection' => config('database.default'),
                ],
            ]);
    }
}
