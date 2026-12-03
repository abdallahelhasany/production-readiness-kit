<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;

final class DiskSpaceCheck extends AbstractCheck
{
    public const WEIGHT = 6;

    public function id(): string
    {
        return 'disk_space';
    }

    public function name(): string
    {
        return 'Enough free disk space';
    }

    public function run(): CheckResult
    {
        $path = config('readiness.disk.path') ?: base_path();
        $free = @disk_free_space($path);
        $total = @disk_total_space($path);

        if ($free === false || $total === false || $total <= 0) {
            return CheckResult::warn("Could not read disk usage for {$path}.", 'Check permissions on the application directory.');
        }

        $percent = round($free / $total * 100, 1);
        $human = round($free / 1024 ** 3, 1).' GB';
        $fail = (float) config('readiness.disk.fail_below_percent', 10);
        $warn = (float) config('readiness.disk.warn_below_percent', 20);

        if ($percent < $fail) {
            return CheckResult::fail("Only {$percent}% free ({$human}).", 'Free space now: rotate logs, prune old backups, clear caches.');
        }

        if ($percent < $warn) {
            return CheckResult::warn("{$percent}% free ({$human}).", 'Plan to free space or grow the volume.');
        }

        return CheckResult::pass("{$percent}% free ({$human}).");
    }
}
