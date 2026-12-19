<?php

namespace App\Listeners;

use App\Events\ApprovalDecided;
use App\Services\InventoryControl\InventoryControlApprovalService;

/**
 * Auto-discovered from app/Listeners. Do not also register it with Event::listen: it would run twice.
 */
class ApplyInventoryControlApprovalDecision
{
    public function handle(ApprovalDecided $event): void
    {
        app(InventoryControlApprovalService::class)->applyDecision($event->approvalRequest);
    }
}
