<?php

namespace App\Jobs;

use App\Services\InventoryControl\ReplenishmentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Hourly: opens refill tasks for pick faces that have fallen below their minimum.
 */
class GenerateReplenishmentTasks implements ShouldQueue
{
    use Queueable;

    public function handle(ReplenishmentService $replenishment): void
    {
        $replenishment->generate();
    }
}
