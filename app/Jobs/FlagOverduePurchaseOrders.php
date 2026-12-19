<?php

namespace App\Jobs;

use App\Services\Purchasing\PurchaseOrderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Daily: alerts Managers and Inventory about open purchase orders past their expected date.
 */
class FlagOverduePurchaseOrders implements ShouldQueue
{
    use Queueable;

    public function handle(PurchaseOrderService $purchaseOrders): void
    {
        $purchaseOrders->notifyOverdue();
    }
}
