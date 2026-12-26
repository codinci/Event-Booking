<?php

namespace App\Jobs;

use App\Operations\Health;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Proves that a worker is really taking jobs off the queue. Unique, so they can't pile up while it is down. */
class WorkerHeartbeat implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function handle(): void
    {
        Cache::put(Health::WORKER, now()->getTimestamp(), 86400);
    }
}
