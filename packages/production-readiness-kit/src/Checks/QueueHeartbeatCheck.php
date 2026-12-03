<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Services\HeartbeatStore;
use Elhasany\ReadinessKit\Support\CheckResult;

final class QueueHeartbeatCheck extends AbstractCheck
{
    public const WEIGHT = 5;

    public function __construct(private readonly HeartbeatStore $heartbeats) {}

    public function id(): string
    {
        return 'queue_heartbeat';
    }

    public function name(): string
    {
        return 'Queue worker heartbeat';
    }

    public function run(): CheckResult
    {
        $age = $this->heartbeats->ageSeconds('queue-worker');
        $limit = (int) config('readiness.heartbeat.queue_max_age_seconds', 900);

        if ($age === null) {
            return CheckResult::warn('No queue worker has processed a heartbeat job yet.', 'Start php artisan queue:work under a supervisor and keep the scheduler running.');
        }

        if ($age > $limit) {
            return CheckResult::fail("Last queue heartbeat was {$age}s ago (limit {$limit}s).", 'Restart the queue worker and check the supervisor.');
        }

        return CheckResult::pass("A worker processed the heartbeat {$age}s ago.");
    }
}
