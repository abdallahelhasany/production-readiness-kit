<?php

namespace Tests\Feature\Readiness;

use Elhasany\ReadinessKit\Services\ResultStore;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\Support\CrashingCheck;
use Tests\Support\FailingCheck;
use Tests\Support\PassingCheck;
use Tests\Support\WarningCheck;
use Tests\TestCase;

class ProdCheckCommandTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir().'/readiness-cmd-'.uniqid();
        File::makeDirectory($this->tmp);
        config(['readiness.store.path' => $this->tmp.'/last.json']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    private function useChecks(array $classes): void
    {
        config(['readiness.checks' => $classes]);
    }

    public function test_exit_code_is_non_zero_when_a_check_fails(): void
    {
        $this->useChecks([PassingCheck::class, FailingCheck::class]);

        $this->artisan('prod:check')
            ->expectsOutputToContain('Fix the broken thing.')
            ->assertExitCode(1);
    }

    public function test_exit_code_is_zero_when_only_warnings_remain(): void
    {
        $this->useChecks([PassingCheck::class, WarningCheck::class]);

        $this->artisan('prod:check')->assertExitCode(0);
    }

    public function test_strict_mode_turns_warnings_into_a_failing_exit_code(): void
    {
        $this->useChecks([PassingCheck::class, WarningCheck::class]);

        $this->artisan('prod:check', ['--strict' => true])->assertExitCode(1);
    }

    public function test_a_crashing_check_is_reported_as_a_failure_instead_of_aborting_the_run(): void
    {
        $this->useChecks([CrashingCheck::class, PassingCheck::class]);

        $exit = Artisan::call('prod:check', ['--json' => true, '--no-store' => true]);
        $data = json_decode(Artisan::output(), true);

        $this->assertSame(1, $exit);
        $this->assertSame('fail', $data['checks'][0]['status']);
        $this->assertStringContainsString('boom', $data['checks'][0]['message']);
        $this->assertSame('pass', $data['checks'][1]['status']);
    }

    public function test_json_output_has_the_documented_shape(): void
    {
        $this->useChecks([PassingCheck::class, WarningCheck::class, FailingCheck::class]);

        $exit = Artisan::call('prod:check', ['--json' => true, '--no-store' => true]);
        $data = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(1, $exit);
        $this->assertEqualsCanonicalizing(
            ['score', 'grade', 'summary', 'environment', 'generated_at', 'checks'],
            array_keys($data),
        );
        $this->assertSame(['pass' => 1, 'warn' => 1, 'fail' => 1], $data['summary']);
        $this->assertSame(50, $data['score']);
        $this->assertSame('D', $data['grade']);
        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'status', 'message', 'hint', 'weight', 'earned'],
            array_keys($data['checks'][1]),
        );
        $this->assertSame(5.0, (float) $data['checks'][1]['earned']);
        $this->assertNull($data['checks'][0]['hint']);
    }

    public function test_the_result_is_stored_for_the_status_page_unless_no_store_is_given(): void
    {
        $this->useChecks([PassingCheck::class]);

        Artisan::call('prod:check', ['--no-store' => true]);
        $this->assertNull(app(ResultStore::class)->load());

        Artisan::call('prod:check');
        $stored = app(ResultStore::class)->load();

        $this->assertSame(100, $stored['score']);
        $this->assertCount(1, $stored['checks']);
    }

    public function test_a_corrupt_stored_result_is_ignored(): void
    {
        File::put($this->tmp.'/last.json', '{not json');

        $this->assertNull(app(ResultStore::class)->load());
    }
}
