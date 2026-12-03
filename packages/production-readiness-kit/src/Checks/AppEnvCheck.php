<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;

final class AppEnvCheck extends AbstractCheck
{
    public const WEIGHT = 6;

    /** @var list<string> */
    private const NON_PRODUCTION = ['local', 'testing', 'dev', 'development'];

    public function id(): string
    {
        return 'app_env';
    }

    public function name(): string
    {
        return 'APP_ENV is not local';
    }

    public function run(): CheckResult
    {
        $env = (string) config('app.env');

        if (in_array(strtolower($env), self::NON_PRODUCTION, true)) {
            return CheckResult::fail("APP_ENV is \"{$env}\".", 'Set APP_ENV=production in .env.');
        }

        return CheckResult::pass("APP_ENV is \"{$env}\".");
    }
}
