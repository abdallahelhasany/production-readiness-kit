<?php

namespace Elhasany\ReadinessKit\Support;

final readonly class BackupResult
{
    /** @param list<string> $pruned file names removed by the retention policy */
    public function __construct(
        public string $path,
        public int $bytes,
        public int $entries,
        public array $pruned,
    ) {}

    public function filename(): string
    {
        return basename($this->path);
    }
}
