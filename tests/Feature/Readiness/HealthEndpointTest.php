<?php

namespace Tests\Feature\Readiness;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthEndpointTest extends TestCase
{
    public function test_the_shallow_endpoint_returns_200_without_touching_dependencies(): void
    {
        $this->breakDatabase();

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonMissingPath('checks')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_the_deep_endpoint_returns_200_when_database_and_cache_work(): void
    {
        $this->getJson('/health?deep=1')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.ok', true)
            ->assertJsonPath('checks.cache.ok', true)
            ->assertJsonStructure(['status', 'timestamp', 'checks' => ['database' => ['ok', 'latency_ms'], 'cache' => ['ok', 'latency_ms']]]);
    }

    public function test_the_deep_endpoint_returns_503_when_the_database_is_unreachable(): void
    {
        $this->breakDatabase();

        $this->getJson('/health?deep=1')
            ->assertStatus(503)
            ->assertJsonPath('status', 'unhealthy')
            ->assertJsonPath('checks.database.ok', false)
            ->assertJsonPath('checks.cache.ok', true);
    }

    public function test_the_deep_endpoint_does_not_leak_the_connection_error(): void
    {
        $this->breakDatabase();

        $body = $this->getJson('/health?deep=1')->assertStatus(503)->getContent();

        $this->assertStringNotContainsString('nonexistent', $body);
    }

    public function test_a_non_boolean_deep_flag_is_rejected(): void
    {
        $this->getJson('/health?deep=maybe')->assertStatus(422);
    }

    private function breakDatabase(): void
    {
        config([
            'database.connections.broken' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/x.sqlite', 'prefix' => ''],
            'database.default' => 'broken',
        ]);
        DB::purge('broken');
    }
}
