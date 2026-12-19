<?php

namespace App\Jobs;

use App\Services\Purchasing\ReorderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Daily 05:00: rebuilds the reorder list and sends the low-stock alert.
 */
class GenerateReorderSuggestions implements ShouldQueue
{
    use Queueable;

    public function handle(ReorderService $reorder): void
    {
        $reorder->generate();
    }
}
