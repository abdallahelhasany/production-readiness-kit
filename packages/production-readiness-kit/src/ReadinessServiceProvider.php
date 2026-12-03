<?php

namespace Elhasany\ReadinessKit;

use Elhasany\ReadinessKit\Console\ProdBackupCommand;
use Elhasany\ReadinessKit\Console\ProdCheckCommand;
use Elhasany\ReadinessKit\Jobs\QueueHeartbeatJob;
use Elhasany\ReadinessKit\Services\HeartbeatStore;
use Elhasany\ReadinessKit\Services\ScoreCalculator;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class ReadinessServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/readiness.php', 'readiness');

        $this->app->singleton(ScoreCalculator::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ProdCheckCommand::class, ProdBackupCommand::class]);

            $this->publishes([
                __DIR__.'/../config/readiness.php' => config_path('readiness.php'),
            ], 'readiness-config');

            $this->publishes([
                __DIR__.'/../stubs/env.production.stub' => base_path('.env.production.example'),
            ], 'readiness-stubs');
        }

        if (config('readiness.health.enabled') && ! $this->app->routesAreCached()) {
            $this->loadRoutesFrom(__DIR__.'/../routes/health.php');
        }

        if (config('readiness.heartbeat.enabled')) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                $schedule->call(fn () => app(HeartbeatStore::class)->touch('scheduler'))
                    ->name('readiness:scheduler-heartbeat')
                    ->everyMinute();

                $schedule->job(new QueueHeartbeatJob)
                    ->name('readiness:queue-heartbeat')
                    ->everyFiveMinutes();
            });
        }
    }
}
