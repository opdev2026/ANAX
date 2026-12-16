<?php

namespace App\Listeners;

use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Events\ApprovalDecided;
use App\Models\CreditRequest;
use App\Services\Customers\CreditRequestService;

/**
 * Auto-discovered from app/Listeners. Do not also register it with Event::listen: it would run twice.
 */
class ApplyCreditRequestDecision
{
    public function handle(ApprovalDecided $event): void
    {
        $request = $event->approvalRequest;

        if ($request->rule_key !== ApprovalRuleKey::CreditTermsGrant || $request->approvable_type !== (new CreditRequest)->getMorphClass()) {
            return;
        }

        if (! in_array($request->status, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true)) {
            return;
        }

        $creditRequest = CreditRequest::query()->find($request->approvable_id);

        if ($creditRequest === null) {
            return;
        }

        app(CreditRequestService::class)->applyDecision($creditRequest, $request);
    }
}
