<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;

final class QueueDriverCheck extends AbstractCheck
{
    public const WEIGHT = 5;

    public function id(): string
    {
        return 'queue_driver';
    }

    public function name(): string
    {
        return 'Queue driver is asynchronous';
    }

    public function run(): CheckResult
    {
        $connection = (string) config('queue.default');
        $driver = (string) config("queue.connections.{$connection}.driver", $connection);

        if (in_array($driver, ['sync', 'null'], true)) {
            return CheckResult::fail("Queue connection \"{$connection}\" uses the {$driver} driver, so jobs run inside the request or are dropped.", 'Set QUEUE_CONNECTION to redis, database or sqs.');
        }

        if (in_array($driver, ['deferred', 'background'], true)) {
            return CheckResult::warn("Queue connection \"{$connection}\" runs jobs in the web process after the response.", 'Use redis, database or sqs for work that must survive a restart.');
        }

        return CheckResult::pass("Queue connection \"{$connection}\" uses the {$driver} driver.");
    }
}
