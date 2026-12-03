<?php

namespace Tests\Feature\Readiness;

use Elhasany\ReadinessKit\Jobs\QueueHeartbeatJob;
use Elhasany\ReadinessKit\ReadinessServiceProvider;
use Elhasany\ReadinessKit\Services\HeartbeatStore;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PackageTest extends TestCase
{
    public function test_the_service_provider_is_auto_discovered_and_registers_both_commands(): void
    {
        $this->assertArrayHasKey(ReadinessServiceProvider::class, $this->app->getLoadedProviders());
        $this->assertArrayHasKey('prod:check', Artisan::all());
        $this->assertArrayHasKey('prod:backup', Artisan::all());
    }

    public function test_the_config_is_merged_so_the_package_works_without_publishing(): void
    {
        $this->assertNotEmpty(config('readiness.checks'));
        $this->assertSame('health', config('readiness.health.path'));
    }

    public function test_the_config_file_and_env_stub_are_publishable(): void
    {
        $config = config_path('readiness.php');
        $stub = base_path('.env.production.example');

        try {
            $this->assertFileDoesNotExist($config);
            Artisan::call('vendor:publish', ['--tag' => 'readiness-config']);
            Artisan::call('vendor:publish', ['--tag' => 'readiness-stubs']);

            $this->assertFileExists($config);
            $this->assertStringContainsString("'weights'", File::get($config));
            $this->assertStringContainsString('APP_DEBUG=false', File::get($stub));
        } finally {
            File::delete([$config, $stub]);
        }
    }

    public function test_the_health_route_is_registered_without_session_middleware(): void
    {
        $route = Route::getRoutes()->getByName('readiness.health');

        $this->assertNotNull($route);
        $this->assertSame('health', $route->uri());
        $this->assertSame([], $route->middleware());
    }

    public function test_the_scheduler_and_queue_heartbeats_are_registered_on_the_schedule(): void
    {
        $names = collect(app(Schedule::class)->events())->map->description->all();

        $this->assertContains('readiness:scheduler-heartbeat', $names);
        $this->assertContains('readiness:queue-heartbeat', $names);
    }

    public function test_running_the_scheduled_heartbeat_writes_the_marker_the_scheduler_check_reads(): void
    {
        config(['readiness.heartbeat.path' => sys_get_temp_dir().'/readiness-hb-'.uniqid()]);
        $store = app(HeartbeatStore::class);
        $this->assertNull($store->ageSeconds('scheduler'));

        $event = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'readiness:scheduler-heartbeat');
        $event->run($this->app);

        $this->assertSame(0, $store->ageSeconds('scheduler'));
        File::deleteDirectory($store->directory());
    }

    public function test_the_queue_heartbeat_job_writes_its_marker(): void
    {
        config(['readiness.heartbeat.path' => sys_get_temp_dir().'/readiness-hb-'.uniqid()]);
        $store = app(HeartbeatStore::class);

        (new QueueHeartbeatJob)->handle($store);

        $this->assertSame(0, $store->ageSeconds('queue-worker'));
        File::deleteDirectory($store->directory());
    }
}
