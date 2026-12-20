<?php

namespace App\Listeners;

use App\Events\ApprovalDecided;
use App\Services\Closeout\NrvWritedownService;

/**
 * Auto-discovered from app/Listeners. Do not also register it with Event::listen: it would run twice.
 */
class ApplyExpiryApprovalDecision
{
    public function handle(ApprovalDecided $event): void
    {
        app(NrvWritedownService::class)->applyDecision($event->approvalRequest);
    }
}
