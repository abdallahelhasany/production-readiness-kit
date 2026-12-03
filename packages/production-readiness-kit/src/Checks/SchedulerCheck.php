<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Services\HeartbeatStore;
use Elhasany\ReadinessKit\Support\CheckResult;

final class SchedulerCheck extends AbstractCheck
{
    public const WEIGHT = 5;

    public function __construct(private readonly HeartbeatStore $heartbeats) {}

    public function id(): string
    {
        return 'scheduler';
    }

    public function name(): string
    {
        return 'Scheduler is running';
    }

    public function run(): CheckResult
    {
        $age = $this->heartbeats->ageSeconds('scheduler');
        $limit = (int) config('readiness.heartbeat.scheduler_max_age_seconds', 300);

        if ($age === null) {
            return CheckResult::warn('The scheduler has not run yet.', 'Add a cron entry: * * * * * php artisan schedule:run');
        }

        if ($age > $limit) {
            return CheckResult::fail("Last scheduled run was {$age}s ago (limit {$limit}s).", 'Check the cron entry: * * * * * php artisan schedule:run');
        }

        return CheckResult::pass("Scheduler ran {$age}s ago.");
    }
}
