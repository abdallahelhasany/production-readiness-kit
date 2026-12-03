<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;

final class CacheDriverCheck extends AbstractCheck
{
    public const WEIGHT = 5;

    public function id(): string
    {
        return 'cache_driver';
    }

    public function name(): string
    {
        return 'Cache driver is persistent';
    }

    public function run(): CheckResult
    {
        $store = (string) config('cache.default');
        $driver = (string) config("cache.stores.{$store}.driver", $store);

        if (in_array($driver, ['array', 'null'], true)) {
            return CheckResult::fail("Cache store \"{$store}\" uses the {$driver} driver and forgets everything per request.", 'Set CACHE_STORE to redis, database, memcached or file.');
        }

        return CheckResult::pass("Cache store \"{$store}\" uses the {$driver} driver.");
    }
}
