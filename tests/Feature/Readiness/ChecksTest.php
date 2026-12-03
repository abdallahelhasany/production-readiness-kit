<?php

namespace Tests\Feature\Readiness;

use Elhasany\ReadinessKit\Checks\AppDebugCheck;
use Elhasany\ReadinessKit\Checks\AppEnvCheck;
use Elhasany\ReadinessKit\Checks\AppKeyCheck;
use Elhasany\ReadinessKit\Checks\CacheDriverCheck;
use Elhasany\ReadinessKit\Checks\DatabaseCheck;
use Elhasany\ReadinessKit\Checks\DiskSpaceCheck;
use Elhasany\ReadinessKit\Checks\EnvFileExposureCheck;
use Elhasany\ReadinessKit\Checks\HttpsCheck;
use Elhasany\ReadinessKit\Checks\MailTransportCheck;
use Elhasany\ReadinessKit\Checks\MigrationsCheck;
use Elhasany\ReadinessKit\Checks\QueueDriverCheck;
use Elhasany\ReadinessKit\Checks\QueueHeartbeatCheck;
use Elhasany\ReadinessKit\Checks\SchedulerCheck;
use Elhasany\ReadinessKit\Checks\SessionCookieCheck;
use Elhasany\ReadinessKit\Checks\WritablePathsCheck;
use Elhasany\ReadinessKit\Services\HeartbeatStore;
use Elhasany\ReadinessKit\Support\CheckResult;
use Elhasany\ReadinessKit\Support\Status;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ChecksTest extends TestCase
{
    use RefreshDatabase;

    protected array $connectionsToTransact = ['sqlite'];

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir().'/readiness-test-'.uniqid();
        File::makeDirectory($this->tmp, 0755, true);
        config(['readiness.heartbeat.path' => $this->tmp.'/heartbeats']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    private function run_(string $class): CheckResult
    {
        return app($class)->run();
    }

    public function test_app_debug_fails_when_on_and_passes_when_off(): void
    {
        config(['app.debug' => true]);
        $this->assertSame(Status::Fail, $this->run_(AppDebugCheck::class)->status);

        config(['app.debug' => false]);
        $this->assertSame(Status::Pass, $this->run_(AppDebugCheck::class)->status);
    }

    public function test_app_key_fails_when_empty_or_wrong_length_and_passes_when_valid(): void
    {
        config(['app.key' => '']);
        $this->assertSame(Status::Fail, $this->run_(AppKeyCheck::class)->status);

        config(['app.key' => 'base64:'.base64_encode('too-short')]);
        $this->assertSame(Status::Fail, $this->run_(AppKeyCheck::class)->status);

        config(['app.cipher' => 'AES-256-CBC', 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->assertSame(Status::Pass, $this->run_(AppKeyCheck::class)->status);
    }

    public function test_app_env_fails_for_local_and_testing_and_passes_for_production_and_staging(): void
    {
        foreach (['local', 'testing', 'development'] as $env) {
            config(['app.env' => $env]);
            $this->assertSame(Status::Fail, $this->run_(AppEnvCheck::class)->status, $env);
        }

        foreach (['production', 'staging'] as $env) {
            config(['app.env' => $env]);
            $this->assertSame(Status::Pass, $this->run_(AppEnvCheck::class)->status, $env);
        }
    }

    public function test_https_fails_on_http_url_warns_when_generated_urls_are_http_and_passes_when_forced(): void
    {
        config(['app.url' => 'http://example.test']);
        $this->assertSame(Status::Fail, $this->run_(HttpsCheck::class)->status);

        config(['app.url' => 'https://example.test']);
        $this->assertSame(Status::Warn, $this->run_(HttpsCheck::class)->status);

        URL::forceHttps(true);
        $this->assertSame(Status::Pass, $this->run_(HttpsCheck::class)->status);
    }

    public function test_session_cookie_requires_secure_and_http_only_and_warns_without_same_site(): void
    {
        config(['session.secure' => null, 'session.http_only' => true, 'session.same_site' => 'lax']);
        $this->assertSame(Status::Fail, $this->run_(SessionCookieCheck::class)->status);

        config(['session.secure' => true, 'session.http_only' => false]);
        $this->assertSame(Status::Fail, $this->run_(SessionCookieCheck::class)->status);

        config(['session.http_only' => true, 'session.same_site' => null]);
        $this->assertSame(Status::Warn, $this->run_(SessionCookieCheck::class)->status);

        config(['session.same_site' => 'lax']);
        $this->assertSame(Status::Pass, $this->run_(SessionCookieCheck::class)->status);
    }

    public function test_database_check_passes_when_reachable_and_fails_when_not(): void
    {
        $this->assertSame(Status::Pass, $this->run_(DatabaseCheck::class)->status);

        $this->breakDatabase();
        $this->assertSame(Status::Fail, $this->run_(DatabaseCheck::class)->status);
    }

    public function test_migrations_check_fails_when_one_is_pending_and_passes_when_all_ran(): void
    {
        $this->assertSame(Status::Pass, $this->run_(MigrationsCheck::class)->status);

        DB::table('migrations')->orderByDesc('id')->limit(1)->delete();
        $result = $this->run_(MigrationsCheck::class);

        $this->assertSame(Status::Fail, $result->status);
        $this->assertStringContainsString('1 migration(s) pending', $result->message);
    }

    public function test_migrations_check_fails_when_the_database_is_down(): void
    {
        $this->breakDatabase();

        $this->assertSame(Status::Fail, $this->run_(MigrationsCheck::class)->status);
    }

    public function test_cache_driver_fails_for_array_and_null_and_passes_for_a_real_store(): void
    {
        foreach (['array', 'null'] as $store) {
            config(['cache.default' => $store, "cache.stores.{$store}.driver" => $store]);
            $this->assertSame(Status::Fail, $this->run_(CacheDriverCheck::class)->status, $store);
        }

        config(['cache.default' => 'file']);
        $this->assertSame(Status::Pass, $this->run_(CacheDriverCheck::class)->status);
    }

    public function test_queue_driver_fails_for_sync_warns_for_deferred_and_passes_for_database(): void
    {
        config(['queue.default' => 'sync', 'queue.connections.sync.driver' => 'sync']);
        $this->assertSame(Status::Fail, $this->run_(QueueDriverCheck::class)->status);

        config(['queue.default' => 'deferred', 'queue.connections.deferred.driver' => 'deferred']);
        $this->assertSame(Status::Warn, $this->run_(QueueDriverCheck::class)->status);

        config(['queue.default' => 'database', 'queue.connections.database.driver' => 'database']);
        $this->assertSame(Status::Pass, $this->run_(QueueDriverCheck::class)->status);
    }

    public function test_queue_heartbeat_warns_when_missing_passes_when_fresh_and_fails_when_stale(): void
    {
        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->assertSame(Status::Warn, $this->run_(QueueHeartbeatCheck::class)->status);

        app(HeartbeatStore::class)->touch('queue-worker');
        $this->assertSame(Status::Pass, $this->run_(QueueHeartbeatCheck::class)->status);

        Carbon::setTestNow('2026-12-03 10:16:00');
        $this->assertSame(Status::Fail, $this->run_(QueueHeartbeatCheck::class)->status);
    }

    public function test_scheduler_warns_when_never_run_passes_when_fresh_and_fails_when_stale(): void
    {
        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->assertSame(Status::Warn, $this->run_(SchedulerCheck::class)->status);

        app(HeartbeatStore::class)->touch('scheduler');
        Carbon::setTestNow('2026-12-03 10:04:00');
        $this->assertSame(Status::Pass, $this->run_(SchedulerCheck::class)->status);

        Carbon::setTestNow('2026-12-03 10:06:00');
        $result = $this->run_(SchedulerCheck::class);
        $this->assertSame(Status::Fail, $result->status);
        $this->assertStringContainsString('360s ago', $result->message);
    }

    public function test_writable_paths_fail_for_a_missing_directory_and_pass_for_a_writable_one(): void
    {
        config(['readiness.writable_paths' => [$this->tmp, $this->tmp.'/missing']]);
        $result = $this->run_(WritablePathsCheck::class);
        $this->assertSame(Status::Fail, $result->status);
        $this->assertStringContainsString('missing', $result->message);

        config(['readiness.writable_paths' => [$this->tmp]]);
        $this->assertSame(Status::Pass, $this->run_(WritablePathsCheck::class)->status);
    }

    public function test_writable_paths_fail_for_a_read_only_directory(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root ignores directory permissions.');
        }

        File::makeDirectory($this->tmp.'/ro', 0555);
        config(['readiness.writable_paths' => [$this->tmp.'/ro']]);

        $this->assertSame(Status::Fail, $this->run_(WritablePathsCheck::class)->status);
    }

    public function test_env_exposure_fails_when_an_env_file_sits_in_public_and_passes_when_clean(): void
    {
        File::makeDirectory($this->tmp.'/public');
        $this->app->usePublicPath($this->tmp.'/public');
        $this->assertSame(Status::Pass, $this->run_(EnvFileExposureCheck::class)->status);

        File::put($this->tmp.'/public/.env.backup', 'APP_KEY=x');
        $this->assertSame(Status::Fail, $this->run_(EnvFileExposureCheck::class)->status);
    }

    public function test_env_exposure_fails_when_the_web_root_is_the_project_root(): void
    {
        $this->app->usePublicPath(base_path());

        $this->assertSame(Status::Fail, $this->run_(EnvFileExposureCheck::class)->status);
    }

    public function test_env_exposure_http_probe_detects_a_served_env_file(): void
    {
        File::makeDirectory($this->tmp.'/public');
        $this->app->usePublicPath($this->tmp.'/public');
        config(['readiness.probes.env_over_http' => true, 'app.url' => 'https://app.test']);

        $served = true;
        Http::fake(function () use (&$served) {
            return $served
                ? Http::response("APP_NAME=x\nAPP_KEY=base64:abc", 200)
                : Http::response('Not found', 404);
        });

        $this->assertSame(Status::Fail, $this->run_(EnvFileExposureCheck::class)->status);

        $served = false;
        $this->assertSame(Status::Pass, $this->run_(EnvFileExposureCheck::class)->status);
    }

    public function test_mail_transport_fails_for_array_warns_for_log_and_local_smtp_and_passes_for_real_smtp(): void
    {
        config(['mail.default' => 'array']);
        $this->assertSame(Status::Fail, $this->run_(MailTransportCheck::class)->status);

        config(['mail.default' => 'log']);
        $this->assertSame(Status::Warn, $this->run_(MailTransportCheck::class)->status);

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1']);
        $this->assertSame(Status::Warn, $this->run_(MailTransportCheck::class)->status);

        config(['mail.mailers.smtp.host' => 'smtp.mailgun.example']);
        $this->assertSame(Status::Pass, $this->run_(MailTransportCheck::class)->status);
    }

    public function test_disk_space_fails_warns_and_passes_by_free_percentage(): void
    {
        config(['readiness.disk.warn_below_percent' => 101, 'readiness.disk.fail_below_percent' => 101]);
        $this->assertSame(Status::Fail, $this->run_(DiskSpaceCheck::class)->status);

        config(['readiness.disk.warn_below_percent' => 101, 'readiness.disk.fail_below_percent' => 0]);
        $this->assertSame(Status::Warn, $this->run_(DiskSpaceCheck::class)->status);

        config(['readiness.disk.warn_below_percent' => 0, 'readiness.disk.fail_below_percent' => 0]);
        $this->assertSame(Status::Pass, $this->run_(DiskSpaceCheck::class)->status);
    }

    public function test_every_failing_check_carries_a_one_line_fix_hint(): void
    {
        config(['app.debug' => true, 'app.key' => '', 'app.env' => 'local']);

        foreach ([AppDebugCheck::class, AppKeyCheck::class, AppEnvCheck::class] as $class) {
            $result = $this->run_($class);
            $this->assertNotEmpty($result->hint, $class);
            $this->assertStringNotContainsString("\n", $result->hint);
        }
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
