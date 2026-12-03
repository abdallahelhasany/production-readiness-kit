<?php

namespace Elhasany\ReadinessKit\Services;

use Elhasany\ReadinessKit\Support\Report;
use Illuminate\Filesystem\Filesystem;

final class ResultStore
{
    public function __construct(private readonly Filesystem $files) {}

    public function path(): string
    {
        return config('readiness.store.path') ?: storage_path('app/readiness/last-check.json');
    }

    public function save(Report $report): void
    {
        $this->files->ensureDirectoryExists(dirname($this->path()));
        $this->files->put($this->path(), json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), true);
    }

    /** @return array<string, mixed>|null */
    public function load(): ?array
    {
        if (! $this->files->exists($this->path())) {
            return null;
        }

        $data = json_decode($this->files->get($this->path()), true);

        return is_array($data) && isset($data['score'], $data['checks']) ? $data : null;
    }
}
