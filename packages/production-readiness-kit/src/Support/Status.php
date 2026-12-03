<?php

namespace Elhasany\ReadinessKit\Support;

enum Status: string
{
    case Pass = 'pass';
    case Warn = 'warn';
    case Fail = 'fail';

    /** Share of a check's weight that this status earns. */
    public function earnedRatio(): float
    {
        return match ($this) {
            self::Pass => 1.0,
            self::Warn => 0.5,
            self::Fail => 0.0,
        };
    }
}
