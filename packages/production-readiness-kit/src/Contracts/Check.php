<?php

namespace Elhasany\ReadinessKit\Contracts;

use Elhasany\ReadinessKit\Support\CheckResult;

interface Check
{
    /** Stable snake_case identifier, also the key in config('readiness.weights'). */
    public function id(): string;

    public function name(): string;

    /** Points this check is worth in the readiness score. */
    public function weight(): int;

    public function run(): CheckResult;
}
