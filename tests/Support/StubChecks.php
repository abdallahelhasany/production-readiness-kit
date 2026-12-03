<?php

namespace Tests\Support;

use Elhasany\ReadinessKit\Contracts\Check;
use Elhasany\ReadinessKit\Support\CheckResult;

abstract class StubCheck implements Check
{
    public function weight(): int
    {
        return 10;
    }

    public function name(): string
    {
        return ucfirst(str_replace('_', ' ', $this->id()));
    }
}

final class PassingCheck extends StubCheck
{
    public function id(): string
    {
        return 'stub_pass';
    }

    public function run(): CheckResult
    {
        return CheckResult::pass('All good.');
    }
}

final class WarningCheck extends StubCheck
{
    public function id(): string
    {
        return 'stub_warn';
    }

    public function run(): CheckResult
    {
        return CheckResult::warn('Could be better.', 'Do the better thing.');
    }
}

final class FailingCheck extends StubCheck
{
    public function id(): string
    {
        return 'stub_fail';
    }

    public function run(): CheckResult
    {
        return CheckResult::fail('Broken.', 'Fix the broken thing.');
    }
}

final class CrashingCheck extends StubCheck
{
    public function id(): string
    {
        return 'stub_crash';
    }

    public function run(): CheckResult
    {
        throw new \RuntimeException('boom');
    }
}
