<?php

namespace Elhasany\ReadinessKit\Support;

final readonly class Outcome
{
    public function __construct(
        public string $id,
        public string $name,
        public int $weight,
        public CheckResult $result,
    ) {}

    public function earned(): float
    {
        return $this->weight * $this->result->status->earnedRatio();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->result->status->value,
            'message' => $this->result->message,
            'hint' => $this->result->hint,
            'weight' => $this->weight,
            'earned' => round($this->earned(), 2),
        ];
    }
}
