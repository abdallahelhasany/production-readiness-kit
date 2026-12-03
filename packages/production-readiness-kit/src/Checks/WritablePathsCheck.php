<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;

final class WritablePathsCheck extends AbstractCheck
{
    public const WEIGHT = 6;

    public function id(): string
    {
        return 'writable_paths';
    }

    public function name(): string
    {
        return 'Storage and cache directories are writable';
    }

    public function run(): CheckResult
    {
        $paths = (array) config('readiness.writable_paths', []);
        $bad = [];

        foreach ($paths as $path) {
            $full = str_starts_with($path, '/') ? $path : base_path($path);

            if (! is_dir($full) || ! is_writable($full)) {
                $bad[] = $path;
            }
        }

        if ($bad !== []) {
            return CheckResult::fail('Not writable or missing: '.implode(', ', $bad).'.', 'Run chown -R www-data storage bootstrap/cache and chmod -R ug+rwX storage bootstrap/cache.');
        }

        return CheckResult::pass(count($paths).' directories are writable.');
    }
}
