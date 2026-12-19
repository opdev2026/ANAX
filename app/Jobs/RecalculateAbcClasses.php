<?php

namespace App\Jobs;

use App\Services\InventoryControl\AbcClassService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Monthly: refreshes the ABC classes from twelve months of cost of goods issued.
 */
class RecalculateAbcClasses implements ShouldQueue
{
    use Queueable;

    public function handle(AbcClassService $abc): void
    {
        $abc->recalculate();
    }
}
