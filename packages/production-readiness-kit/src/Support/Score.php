<?php

namespace Elhasany\ReadinessKit\Support;

final readonly class Score
{
    public function __construct(
        public float $earned,
        public int $total,
        public int $points,
        public string $grade,
    ) {}

    public static function gradeFor(int $points): string
    {
        return match (true) {
            $points >= 90 => 'A',
            $points >= 80 => 'B',
            $points >= 70 => 'C',
            $points >= 50 => 'D',
            default => 'F',
        };
    }
}
