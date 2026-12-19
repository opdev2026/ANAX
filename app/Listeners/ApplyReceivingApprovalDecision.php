<?php

namespace App\Listeners;

use App\Enums\ApprovalStatus;
use App\Events\ApprovalDecided;
use App\Services\Receiving\ReceivingService;

/**
 * Auto-discovered from app/Listeners. Do not also register it with Event::listen: it would run twice.
 */
class ApplyReceivingApprovalDecision
{
    public function handle(ApprovalDecided $event): void
    {
        $request = $event->approvalRequest;

        if (! in_array($request->status, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true)) {
            return;
        }

        app(ReceivingService::class)->applyApprovalDecision($request);
    }
}
