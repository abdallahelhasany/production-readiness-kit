<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DatabaseCheck extends AbstractCheck
{
    public const WEIGHT = 10;

    public function id(): string
    {
        return 'database';
    }

    public function name(): string
    {
        return 'Database is reachable';
    }

    public function run(): CheckResult
    {
        $connection = (string) config('database.default');

        try {
            DB::connection($connection)->select('select 1');
        } catch (Throwable) {
            return CheckResult::fail("Cannot query the \"{$connection}\" connection.", 'Check the DB_* values in .env and that the database server is up.');
        }

        return CheckResult::pass("Connected to \"{$connection}\".");
    }
}
