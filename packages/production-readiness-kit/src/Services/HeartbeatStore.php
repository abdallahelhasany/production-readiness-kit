<?php

namespace Elhasany\ReadinessKit\Services;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;

/**
 * Tiny marker files that prove the scheduler and a queue worker are alive.
 */
final class HeartbeatStore
{
    public function __construct(private readonly Filesystem $files) {}

    public function directory(): string
    {
        return config('readiness.heartbeat.path') ?: storage_path('framework/readiness');
    }

    public function touch(string $name): void
    {
        $this->files->ensureDirectoryExists($this->directory());
        $this->files->put($this->directory().'/'.$name, (string) Carbon::now()->getTimestamp(), true);
    }

    /** Seconds since the marker was last written, or null when it never was. */
    public function ageSeconds(string $name): ?int
    {
        $file = $this->directory().'/'.$name;

        if (! $this->files->exists($file)) {
            return null;
        }

        $written = (int) trim($this->files->get($file));

        return max(0, Carbon::now()->getTimestamp() - $written);
    }
}
