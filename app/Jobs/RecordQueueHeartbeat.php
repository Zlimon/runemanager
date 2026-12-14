<?php

namespace App\Jobs;

use App\Services\Instance\RuntimeHealth;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Dispatched by the scheduler every minute; running it proves a queue worker
 * is alive. Read by RuntimeHealth. Unique, so while no worker runs at most one
 * waits in the queue instead of one a minute piling up.
 */
class RecordQueueHeartbeat implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Releases the uniqueness lock if a queued copy is never run. */
    public int $uniqueFor = 600;

    public function handle(): void
    {
        Cache::forever(RuntimeHealth::QUEUE_KEY, now()->timestamp);
    }
}
