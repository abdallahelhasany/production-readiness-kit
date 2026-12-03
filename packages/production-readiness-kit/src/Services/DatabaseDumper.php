<?php

namespace Elhasany\ReadinessKit\Services;

use Elhasany\ReadinessKit\Support\BackupException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class DatabaseDumper
{
    /**
     * Dump the configured database into $directory.
     *
     * @return array{path: string, entry: string, driver: string}
     */
    public function dump(string $directory): array
    {
        $name = config('readiness.backup.connection') ?: config('database.default');
        $connection = DB::connection($name);
        $driver = $connection->getDriverName();

        return match ($driver) {
            'sqlite' => $this->sqlite($connection, $directory),
            'mysql', 'mariadb' => $this->mysql((array) config("database.connections.{$name}"), $directory),
            'pgsql' => $this->postgres((array) config("database.connections.{$name}"), $directory),
            default => throw new BackupException("Database driver \"{$driver}\" is not supported by prod:backup."),
        };
    }

    /** @return array{path: string, entry: string, driver: string} */
    private function sqlite(Connection $connection, string $directory): array
    {
        if ($connection->transactionLevel() > 0) {
            throw new BackupException('Cannot back up a SQLite database inside an open transaction.');
        }

        $target = $directory.'/database.sqlite';

        try {
            $connection->statement('VACUUM INTO ?', [$target]);
        } catch (\Throwable $e) {
            throw new BackupException('SQLite dump failed: '.$e->getMessage(), 0, $e);
        }

        return ['path' => $target, 'entry' => 'database/database.sqlite', 'driver' => 'sqlite'];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{path: string, entry: string, driver: string}
     */
    private function mysql(array $config, string $directory): array
    {
        $binary = $this->binary((string) config('readiness.backup.mysqldump', 'mysqldump'));
        $target = $directory.'/dump.sql';

        $command = [
            $binary, '--single-transaction', '--quick', '--routines', '--no-tablespaces',
            '--host='.($config['host'] ?? '127.0.0.1'),
            '--port='.($config['port'] ?? 3306),
            '--user='.($config['username'] ?? ''),
            '--result-file='.$target,
            (string) ($config['database'] ?? ''),
        ];

        $this->execute($command, ['MYSQL_PWD' => (string) ($config['password'] ?? '')], 'mysqldump');

        return ['path' => $target, 'entry' => 'database/dump.sql', 'driver' => 'mysql'];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{path: string, entry: string, driver: string}
     */
    private function postgres(array $config, string $directory): array
    {
        $binary = $this->binary((string) config('readiness.backup.pg_dump', 'pg_dump'));
        $target = $directory.'/dump.sql';

        $command = [
            $binary, '--no-owner',
            '--host='.($config['host'] ?? '127.0.0.1'),
            '--port='.($config['port'] ?? 5432),
            '--username='.($config['username'] ?? ''),
            '--file='.$target,
            (string) ($config['database'] ?? ''),
        ];

        $this->execute($command, ['PGPASSWORD' => (string) ($config['password'] ?? '')], 'pg_dump');

        return ['path' => $target, 'entry' => 'database/dump.sql', 'driver' => 'pgsql'];
    }

    private function binary(string $name): string
    {
        $found = str_contains($name, '/') && is_executable($name) ? $name : (new ExecutableFinder)->find($name);

        return $found ?? throw new BackupException("Cannot find \"{$name}\". Install it or set its path in config/readiness.php.");
    }

    /**
     * @param  list<string>  $command
     * @param  array<string, string>  $env
     */
    private function execute(array $command, array $env, string $label): void
    {
        $process = new Process($command, null, $env, null, (float) config('readiness.backup.timeout', 300));
        $process->run();

        if (! $process->isSuccessful()) {
            throw new BackupException("{$label} failed: ".trim($process->getErrorOutput()));
        }
    }
}
