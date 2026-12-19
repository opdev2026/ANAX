<?php

namespace App\Listeners;

use App\Events\StockMoved;
use App\Services\Inventory\StockSummaryService;

/**
 * Auto-discovered from app/Listeners. Do not also register it with Event::listen: it would run twice.
 */
class RefreshStockSummary
{
    public function handle(StockMoved $event): void
    {
        app(StockSummaryService::class)->refreshForMovement($event->movement);
    }
}
