<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;

final class AppDebugCheck extends AbstractCheck
{
    public const WEIGHT = 10;

    public function id(): string
    {
        return 'app_debug';
    }

    public function name(): string
    {
        return 'APP_DEBUG is off';
    }

    public function run(): CheckResult
    {
        if (config('app.debug')) {
            return CheckResult::fail('Debug mode is on and error pages can leak secrets.', 'Set APP_DEBUG=false in .env.');
        }

        return CheckResult::pass('Debug mode is off.');
    }
}
