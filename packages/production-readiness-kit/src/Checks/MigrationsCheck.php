<?php

namespace Elhasany\ReadinessKit\Checks;

use Elhasany\ReadinessKit\Support\CheckResult;
use Illuminate\Database\Migrations\Migrator;
use Throwable;

final class MigrationsCheck extends AbstractCheck
{
    public const WEIGHT = 8;

    public function __construct(private readonly Migrator $migrator) {}

    public function id(): string
    {
        return 'migrations';
    }

    public function name(): string
    {
        return 'No pending migrations';
    }

    public function run(): CheckResult
    {
        try {
            $repository = $this->migrator->getRepository();

            if (! $repository->repositoryExists()) {
                return CheckResult::fail('The migrations table does not exist.', 'Run php artisan migrate --force.');
            }

            $files = $this->migrator->getMigrationFiles(
                array_merge($this->migrator->paths(), [database_path('migrations')]),
            );
            $pending = array_diff(array_keys($files), $repository->getRan());
        } catch (Throwable) {
            return CheckResult::fail('Could not read migration state.', 'Make the database reachable, then run php artisan migrate --force.');
        }

        if ($pending !== []) {
            return CheckResult::fail(count($pending).' migration(s) pending.', 'Run php artisan migrate --force.');
        }

        return CheckResult::pass('All migrations have run.');
    }
}
