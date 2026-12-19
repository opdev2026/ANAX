<?php

namespace App\Jobs;

use App\Services\InventoryControl\StockCountService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Weekly: proposes the cycle counts that are due for each ABC class in each warehouse.
 */
class ProposeCycleCounts implements ShouldQueue
{
    use Queueable;

    public function handle(StockCountService $counts): void
    {
        $counts->proposeDueCycleCounts(now());
    }
}
