<?php

namespace Elhasany\ReadinessKit\Services;

use Elhasany\ReadinessKit\Support\Outcome;
use Elhasany\ReadinessKit\Support\Score;

final class ScoreCalculator
{
    /** @param list<Outcome> $outcomes */
    public function calculate(array $outcomes): Score
    {
        $total = array_sum(array_map(fn (Outcome $o) => $o->weight, $outcomes));
        $earned = array_sum(array_map(fn (Outcome $o) => $o->earned(), $outcomes));

        $points = $total > 0 ? (int) round($earned / $total * 100) : 0;

        return new Score($earned, $total, $points, Score::gradeFor($points));
    }
}
