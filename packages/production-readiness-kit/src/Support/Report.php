<?php

namespace Elhasany\ReadinessKit\Support;

use Carbon\CarbonImmutable;

final readonly class Report
{
    /** @param list<Outcome> $outcomes */
    public function __construct(
        public array $outcomes,
        public Score $score,
        public CarbonImmutable $generatedAt,
        public string $environment,
    ) {}

    public function count(Status $status): int
    {
        return count(array_filter($this->outcomes, fn (Outcome $o) => $o->result->status === $status));
    }

    public function hasFailures(): bool
    {
        return $this->count(Status::Fail) > 0;
    }

    public function hasWarnings(): bool
    {
        return $this->count(Status::Warn) > 0;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'score' => $this->score->points,
            'grade' => $this->score->grade,
            'summary' => [
                'pass' => $this->count(Status::Pass),
                'warn' => $this->count(Status::Warn),
                'fail' => $this->count(Status::Fail),
            ],
            'environment' => $this->environment,
            'generated_at' => $this->generatedAt->toIso8601String(),
            'checks' => array_map(fn (Outcome $o) => $o->toArray(), $this->outcomes),
        ];
    }
}
