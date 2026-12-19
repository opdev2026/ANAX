<?php

namespace App\Listeners;

use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Events\ApprovalDecided;
use App\Models\PurchaseOrder;
use App\Services\Purchasing\PurchaseOrderService;

/**
 * Auto-discovered from app/Listeners. Do not also register it with Event::listen: it would run twice.
 */
class ApplyPurchaseOrderDecision
{
    public function handle(ApprovalDecided $event): void
    {
        $request = $event->approvalRequest;

        if ($request->rule_key !== ApprovalRuleKey::PurchaseOrderOverValue || $request->approvable_type !== (new PurchaseOrder)->getMorphClass()) {
            return;
        }

        if (! in_array($request->status, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true)) {
            return;
        }

        $purchaseOrder = PurchaseOrder::query()->find($request->approvable_id);

        if ($purchaseOrder === null) {
            return;
        }

        app(PurchaseOrderService::class)->applyApprovalDecision($purchaseOrder, $request);
    }
}
