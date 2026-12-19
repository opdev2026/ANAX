<?php

namespace App\Services\InventoryControl;

use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Models\ApprovalRequest;
use App\Models\Disposal;
use App\Models\StockAdjustment;
use App\Models\StockCount;
use App\Models\User;

/**
 * Applies a decided approval to the inventory control document it was raised on. Called by the auto-discovered
 * ApplyInventoryControlApprovalDecision listener for every ApprovalDecided event.
 */
class InventoryControlApprovalService
{
    public function __construct(
        private StockCountService $counts,
        private AdjustmentService $adjustments,
        private DisposalService $disposals,
    ) {}

    public function applyDecision(ApprovalRequest $request): void
    {
        if (! in_array($request->status, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true)) {
            return;
        }

        $approved = $request->status === ApprovalStatus::Approved;

        if ($request->approvable_type === (new StockCount)->getMorphClass() && $request->rule_key === ApprovalRuleKey::CountVariance) {
            if ($approved) {
                $this->counts->markApprovedByDecision(StockCount::query()->findOrFail($request->approvable_id), (int) $request->decided_by);
            }

            return;
        }

        if ($request->approvable_type === (new StockAdjustment)->getMorphClass() && $request->rule_key === ApprovalRuleKey::StockAdjustmentOverValue) {
            $adjustment = StockAdjustment::query()->findOrFail($request->approvable_id);

            if ($approved) {
                $this->adjustments->postApproved(User::query()->findOrFail($request->decided_by), $adjustment);
            } else {
                $this->adjustments->markRejected($adjustment);
            }

            return;
        }

        if ($request->approvable_type === (new Disposal)->getMorphClass() && $request->rule_key === ApprovalRuleKey::WriteOff) {
            $disposal = Disposal::query()->findOrFail($request->approvable_id);

            if ($approved) {
                $this->disposals->postApproved(User::query()->findOrFail($request->decided_by), $disposal);
            } else {
                $this->disposals->markRejected($disposal);
            }
        }
    }
}
