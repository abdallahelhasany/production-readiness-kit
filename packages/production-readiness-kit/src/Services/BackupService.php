<?php

namespace Elhasany\ReadinessKit\Services;

use Elhasany\ReadinessKit\Support\BackupException;
use Elhasany\ReadinessKit\Support\BackupResult;
use Illuminate\Contracts\Filesystem\Factory as DiskFactory;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use ZipArchive;

final class BackupService
{
    private const NAME_PATTERN = '/^backup-\d{8}-\d{6}-\d{3}\.zip$/';

    public function __construct(
        private readonly Filesystem $files,
        private readonly DatabaseDumper $dumper,
        private readonly ArchiveVerifier $verifier,
        private readonly DiskFactory $disks,
    ) {}

    public function directory(): string
    {
        return config('readiness.backup.path') ?: storage_path('backups');
    }

    /**
     * Dump the database, zip the storage disks, verify the archive, then prune old archives.
     */
    public function run(?int $keep = null, bool $database = true, bool $storage = true): BackupResult
    {
        $keep ??= (int) config('readiness.backup.retention', 7);

        if ($keep < 1) {
            throw new BackupException('Retention must keep at least one backup.');
        }

        if (! $database && ! $storage) {
            throw new BackupException('Nothing to back up: both the database and storage are excluded.');
        }

        $directory = $this->directory();
        $this->files->ensureDirectoryExists($directory);

        $final = $directory.'/'.$this->nextName($directory);
        $partial = $final.'.partial';
        $scratch = sys_get_temp_dir().'/readiness-'.Str::random(10);
        $this->files->ensureDirectoryExists($scratch);

        try {
            $this->build($partial, $scratch, $database, $storage);
            $count = $this->verifier->verify($partial);

            $this->files->move($partial, $final);
        } finally {
            $this->files->deleteDirectory($scratch);
            $this->files->delete($partial);
        }

        $pruned = $this->prune($directory, $keep);

        return new BackupResult($final, (int) filesize($final), $count, $pruned);
    }

    /** @return list<string> file names of existing archives, newest first */
    public function archives(): array
    {
        $directory = $this->directory();

        if (! $this->files->isDirectory($directory)) {
            return [];
        }

        $names = array_values(array_filter(
            array_map('basename', $this->files->glob($directory.'/backup-*.zip') ?: []),
            fn (string $name) => preg_match(self::NAME_PATTERN, $name) === 1,
        ));

        rsort($names);

        return $names;
    }

    /** @return list<string> names that were removed */
    public function prune(string $directory, int $keep): array
    {
        $removed = array_slice($this->archives(), $keep);

        foreach ($removed as $name) {
            $this->files->delete($directory.'/'.$name);
        }

        return $removed;
    }

    private function nextName(string $directory): string
    {
        $time = Carbon::now();

        do {
            $name = 'backup-'.$time->format('Ymd-His-v').'.zip';
            $time = $time->copy()->addMillisecond();
        } while ($this->files->exists($directory.'/'.$name));

        return $name;
    }

    private function build(string $archive, string $scratch, bool $database, bool $storage): int
    {
        $zip = new ZipArchive;

        if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new BackupException("Cannot create {$archive}.");
        }

        $manifestFiles = [];
        $databaseInfo = null;

        if ($database) {
            $dump = $this->dumper->dump($scratch);
            $zip->addFile($dump['path'], $dump['entry']);
            $manifestFiles[] = $this->describe($dump['entry'], $dump['path']);
            $databaseInfo = ['driver' => $dump['driver'], 'entry' => $dump['entry']];
        }

        if ($storage) {
            foreach ($this->storageFiles() as $entry => $path) {
                $zip->addFile($path, $entry);
                $manifestFiles[] = $this->describe($entry, $path);
            }
        }

        $zip->addFromString('manifest.json', json_encode([
            'app' => config('app.name'),
            'environment' => config('app.env'),
            'created_at' => Carbon::now()->toIso8601String(),
            'database' => $databaseInfo,
            'files' => $manifestFiles,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        if (! $zip->close()) {
            throw new BackupException('Could not finish writing the archive.');
        }

        return count($manifestFiles) + 1;
    }

    /**
     * Local disk files keyed by their name inside the archive.
     *
     * @return array<string, string>
     */
    private function storageFiles(): array
    {
        $skip = realpath($this->directory()) ?: $this->directory();
        $found = [];

        foreach ((array) config('readiness.backup.disks', []) as $name) {
            if (config("filesystems.disks.{$name}.driver") !== 'local') {
                throw new BackupException("Disk \"{$name}\" is not a local disk and cannot be zipped.");
            }

            $disk = $this->disks->disk($name);

            foreach ($disk->allFiles() as $relative) {
                $path = $disk->path($relative);

                if (str_starts_with((string) realpath($path), $skip.'/')) {
                    continue;
                }

                $found["storage/{$name}/{$relative}"] = $path;
            }
        }

        return $found;
    }

    /** @return array{name: string, size: int, sha256: string} */
    private function describe(string $entry, string $path): array
    {
        return [
            'name' => $entry,
            'size' => (int) filesize($path),
            'sha256' => (string) hash_file('sha256', $path),
        ];
    }
}
