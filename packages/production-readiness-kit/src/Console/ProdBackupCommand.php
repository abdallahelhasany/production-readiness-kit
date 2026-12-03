<?php

namespace Elhasany\ReadinessKit\Console;

use Elhasany\ReadinessKit\Services\BackupService;
use Elhasany\ReadinessKit\Support\BackupException;
use Illuminate\Console\Command;

final class ProdBackupCommand extends Command
{
    protected $signature = 'prod:backup
        {--keep= : Number of newest backups to keep (default: config readiness.backup.retention)}
        {--no-database : Skip the database dump}
        {--no-storage : Skip the storage disks}';

    protected $description = 'Dump the database, zip the storage disks, verify the archive and prune old backups';

    public function handle(BackupService $backups): int
    {
        $keep = $this->option('keep');

        if ($keep !== null && (! ctype_digit((string) $keep) || (int) $keep < 1)) {
            $this->components->error('--keep must be a whole number of at least 1.');

            return self::FAILURE;
        }

        try {
            $result = $backups->run(
                $keep === null ? null : (int) $keep,
                ! $this->option('no-database'),
                ! $this->option('no-storage'),
            );
        } catch (BackupException $e) {
            $this->components->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Backup written: '.$result->path);
        $this->components->twoColumnDetail('Size', $this->size($result->bytes));
        $this->components->twoColumnDetail('Entries', (string) $result->entries);
        $this->components->twoColumnDetail('Verified', 'readable, every checksum matches the manifest');
        $this->components->twoColumnDetail('Pruned', $result->pruned === [] ? 'none' : implode(', ', $result->pruned));

        return self::SUCCESS;
    }

    private function size(int $bytes): string
    {
        foreach (['B', 'KB', 'MB', 'GB'] as $i => $unit) {
            if ($bytes < 1024 ** ($i + 1) || $unit === 'GB') {
                return $i === 0 ? "{$bytes} B" : round($bytes / 1024 ** $i, 1)." {$unit}";
            }
        }

        return "{$bytes} B";
    }
}
