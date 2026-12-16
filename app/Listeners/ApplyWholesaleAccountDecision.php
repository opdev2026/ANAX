<?php

namespace App\Listeners;

use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Events\ApprovalDecided;
use App\Models\Customer;
use App\Models\User;
use App\Services\Customers\CustomerService;

/**
 * Auto-discovered from app/Listeners. Do not also register it with Event::listen: it would run twice.
 */
class ApplyWholesaleAccountDecision
{
    public function handle(ApprovalDecided $event): void
    {
        $request = $event->approvalRequest;

        if ($request->rule_key !== ApprovalRuleKey::WholesaleAccountApproval || $request->approvable_type !== (new Customer)->getMorphClass()) {
            return;
        }

        $customer = Customer::query()->withTrashed()->find($request->approvable_id);

        if ($customer === null) {
            return;
        }

        app(CustomerService::class)->applyAccountDecision(
            $customer,
            $request->status === ApprovalStatus::Approved,
            User::query()->findOrFail($request->decided_by),
            $request->decision_reason,
        );
    }
}
