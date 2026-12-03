<?php

namespace Elhasany\ReadinessKit\Support;

final readonly class CheckResult
{
    private function __construct(
        public Status $status,
        public string $message,
        public ?string $hint = null,
    ) {}

    public static function pass(string $message): self
    {
        return new self(Status::Pass, $message);
    }

    public static function warn(string $message, string $hint): self
    {
        return new self(Status::Warn, $message, $hint);
    }

    public static function fail(string $message, string $hint): self
    {
        return new self(Status::Fail, $message, $hint);
    }

    public function passed(): bool
    {
        return $this->status === Status::Pass;
    }
}
