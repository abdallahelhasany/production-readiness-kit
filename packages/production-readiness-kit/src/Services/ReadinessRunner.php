<?php

namespace Elhasany\ReadinessKit\Services;

use Carbon\CarbonImmutable;
use Elhasany\ReadinessKit\Contracts\Check;
use Elhasany\ReadinessKit\Support\CheckResult;
use Elhasany\ReadinessKit\Support\Outcome;
use Elhasany\ReadinessKit\Support\Report;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Str;
use Throwable;

final class ReadinessRunner
{
    public function __construct(
        private readonly Container $container,
        private readonly ScoreCalculator $calculator,
    ) {}

    /** @return list<Check> */
    public function checks(): array
    {
        return array_map(
            fn (string $class): Check => $this->container->make($class),
            array_values((array) config('readiness.checks', [])),
        );
    }

    public function run(): Report
    {
        $outcomes = [];

        foreach ($this->checks() as $check) {
            try {
                $result = $check->run();
            } catch (Throwable $e) {
                $result = CheckResult::fail(
                    'Check crashed: '.Str::limit($e->getMessage(), 140),
                    'Fix the underlying error and run prod:check again.',
                );
            }

            $outcomes[] = new Outcome($check->id(), $check->name(), $check->weight(), $result);
        }

        return new Report(
            $outcomes,
            $this->calculator->calculate($outcomes),
            CarbonImmutable::now(),
            (string) config('app.env'),
        );
    }
}
