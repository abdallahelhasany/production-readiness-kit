<?php

namespace Elhasany\ReadinessKit\Jobs;

use Elhasany\ReadinessKit\Services\HeartbeatStore;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Dispatched by the scheduler. When a worker runs it, the queue is provably processing jobs. */
final class QueueHeartbeatJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function handle(HeartbeatStore $heartbeats): void
    {
        $heartbeats->touch('queue-worker');
    }
}
