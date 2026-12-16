<?php

namespace App\Listeners;

use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Events\ApprovalDecided;
use App\Models\PriceListItem;
use App\Services\Pricing\PriceService;

/**
 * Auto-discovered from app/Listeners. Do not also register it with Event::listen: it would run twice.
 */
class ApplyPriceApprovalDecision
{
    public function handle(ApprovalDecided $event): void
    {
        $request = $event->approvalRequest;

        if ($request->rule_key !== ApprovalRuleKey::PriceBelowCost || $request->approvable_type !== (new PriceListItem)->getMorphClass()) {
            return;
        }

        $item = PriceListItem::query()->find($request->approvable_id);

        if ($item === null) {
            return;
        }

        app(PriceService::class)->applyApprovalDecision($item, $request->status === ApprovalStatus::Approved);
    }
}
