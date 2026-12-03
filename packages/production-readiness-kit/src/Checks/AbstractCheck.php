<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Contracts\Check;

abstract class AbstractCheck implements Check
{
    /** Default weight, overridable through config('readiness.weights'). */
    public const WEIGHT = 0;

    public function weight(): int
    {
        return (int) config('readiness.weights.'.$this->id(), static::WEIGHT);
    }
}
