<?php

namespace Elhasany\ReadinessKit\Console;

use Elhasany\ReadinessKit\Services\ReadinessRunner;
use Elhasany\ReadinessKit\Services\ResultStore;
use Elhasany\ReadinessKit\Support\Status;
use Illuminate\Console\Command;

final class ProdCheckCommand extends Command
{
    protected $signature = 'prod:check
        {--json : Print the report as JSON for CI}
        {--strict : Exit non-zero on warnings too}
        {--no-store : Do not save the result for the status page}';

    protected $description = 'Run the production readiness checks and score the application';

    public function handle(ReadinessRunner $runner, ResultStore $store): int
    {
        $report = $runner->run();

        if (! $this->option('no-store')) {
            $store->save($report);
        }

        $failed = $report->hasFailures() || ($this->option('strict') && $report->hasWarnings());

        if ($this->option('json')) {
            $this->line((string) json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        $this->components->info('Production readiness for '.config('app.name').' ('.$report->environment.')');

        $this->table(
            ['Status', 'Check', 'Pts', 'Result', 'Fix'],
            array_map(fn ($o) => [
                $this->badge($o->result->status),
                $o->name,
                $o->weight,
                $o->result->message,
                $o->result->hint ?? '',
            ], $report->outcomes),
        );

        $this->line(sprintf(
            ' Score <options=bold>%d/100</> (grade %s)   %d passed, %d warnings, %d failed',
            $report->score->points,
            $report->score->grade,
            $report->count(Status::Pass),
            $report->count(Status::Warn),
            $report->count(Status::Fail),
        ));
        $this->newLine();

        if ($failed) {
            $this->components->error('Not ready for production.');

            return self::FAILURE;
        }

        $this->components->info($report->hasWarnings() ? 'Ready, with warnings.' : 'Ready for production.');

        return self::SUCCESS;
    }

    private function badge(Status $status): string
    {
        return match ($status) {
            Status::Pass => '<fg=green>PASS</>',
            Status::Warn => '<fg=yellow>WARN</>',
            Status::Fail => '<fg=red>FAIL</>',
        };
    }
}
