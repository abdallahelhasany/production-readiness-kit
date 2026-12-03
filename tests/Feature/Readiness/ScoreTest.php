<?php

namespace Tests\Feature\Readiness;

use Elhasany\ReadinessKit\Services\HeartbeatStore;
use Elhasany\ReadinessKit\Services\ReadinessRunner;
use Elhasany\ReadinessKit\Services\ScoreCalculator;
use Elhasany\ReadinessKit\Support\CheckResult;
use Elhasany\ReadinessKit\Support\Outcome;
use Elhasany\ReadinessKit\Support\Score;
use Elhasany\ReadinessKit\Support\Status;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ScoreTest extends TestCase
{
    use RefreshDatabase;

    protected array $connectionsToTransact = ['sqlite'];

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir().'/readiness-score-'.uniqid();
        File::makeDirectory($this->tmp.'/public', 0755, true);
        config(['readiness.heartbeat.path' => $this->tmp.'/heartbeats']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    public function test_default_weights_sum_to_exactly_100(): void
    {
        $this->assertSame(100, array_sum(config('readiness.weights')));
    }

    public function test_the_weights_of_the_configured_checks_sum_to_100_and_match_the_config_keys(): void
    {
        $checks = app(ReadinessRunner::class)->checks();

        $this->assertSame(100, array_sum(array_map(fn ($c) => $c->weight(), $checks)));
        $this->assertEqualsCanonicalizing(
            array_keys(config('readiness.weights')),
            array_map(fn ($c) => $c->id(), $checks),
        );
    }

    public function test_a_pass_earns_full_weight_a_warning_half_and_a_failure_nothing(): void
    {
        $outcomes = [
            new Outcome('a', 'A', 50, CheckResult::pass('ok')),
            new Outcome('b', 'B', 30, CheckResult::warn('meh', 'fix')),
            new Outcome('c', 'C', 20, CheckResult::fail('bad', 'fix')),
        ];

        $score = (new ScoreCalculator)->calculate($outcomes);

        $this->assertSame(65, $score->points);
        $this->assertSame('D', $score->grade);
    }

    public function test_score_stays_out_of_100_when_weights_are_customised(): void
    {
        $outcomes = [
            new Outcome('a', 'A', 3, CheckResult::pass('ok')),
            new Outcome('b', 'B', 1, CheckResult::fail('bad', 'fix')),
        ];

        $this->assertSame(75, (new ScoreCalculator)->calculate($outcomes)->points);
        $this->assertSame(0, (new ScoreCalculator)->calculate([])->points);
    }

    public function test_grades_have_fixed_boundaries(): void
    {
        $this->assertSame(
            ['A', 'A', 'B', 'C', 'D', 'F'],
            array_map(fn (int $p) => Score::gradeFor($p), [100, 90, 80, 70, 50, 49]),
        );
    }

    public function test_a_fully_failing_environment_scores_zero(): void
    {
        config([
            'app.debug' => true,
            'app.key' => '',
            'app.env' => 'local',
            'app.url' => 'http://example.test',
            'session.secure' => false,
            'cache.default' => 'array',
            'queue.default' => 'sync',
            'readiness.writable_paths' => ['/nonexistent-readiness-dir'],
            'mail.default' => 'array',
            'readiness.disk.fail_below_percent' => 101,
            'readiness.disk.warn_below_percent' => 101,
        ]);
        $this->app->usePublicPath(base_path());

        Carbon::setTestNow('2026-12-03 08:00:00');
        app(HeartbeatStore::class)->touch('scheduler');
        app(HeartbeatStore::class)->touch('queue-worker');
        Carbon::setTestNow('2026-12-03 12:00:00');

        config([
            'database.connections.broken' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/x.sqlite', 'prefix' => ''],
            'database.default' => 'broken',
        ]);
        DB::purge('broken');

        $report = app(ReadinessRunner::class)->run();

        $this->assertSame(0, $report->score->points);
        $this->assertSame('F', $report->score->grade);
        $this->assertSame(15, $report->count(Status::Fail));
    }

    public function test_a_fully_configured_environment_scores_100(): void
    {
        $this->app->usePublicPath($this->tmp.'/public');
        URL::forceHttps(true);

        config([
            'app.debug' => false,
            'app.env' => 'production',
            'app.cipher' => 'AES-256-CBC',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'app.url' => 'https://example.test',
            'session.secure' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
            'cache.default' => 'file',
            'queue.default' => 'database',
            'queue.connections.database.driver' => 'database',
            'readiness.writable_paths' => [$this->tmp],
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.mailgun.example',
            'readiness.disk.fail_below_percent' => 0,
            'readiness.disk.warn_below_percent' => 0,
        ]);

        app(HeartbeatStore::class)->touch('scheduler');
        app(HeartbeatStore::class)->touch('queue-worker');

        $report = app(ReadinessRunner::class)->run();

        $this->assertSame([], array_filter($report->outcomes, fn (Outcome $o) => ! $o->result->passed()));
        $this->assertSame(100, $report->score->points);
        $this->assertSame('A', $report->score->grade);
    }
}
