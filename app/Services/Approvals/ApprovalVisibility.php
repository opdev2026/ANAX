<?php

namespace App\Services\Approvals;

use App\Filament\Resources\ApprovalRequests\Concerns\ResolvesApprovalDecisions;
use App\Models\ApprovalRequest;

/**
 * Whether the signed-in user may show Approve or Reject on a table row. On a list that resolves the decision scope once
 * per request (ResolvesApprovalDecisions), so no row queries the database; elsewhere it checks the permission and that the
 * user did not raise the request.
 */
final class ApprovalVisibility
{
    public static function canDecide(?ApprovalRequest $request, mixed $livewire, string $permission): bool
    {
        $user = auth()->user();

        if ($request === null || $user === null) {
            return false;
        }

        if (is_object($livewire) && in_array(ResolvesApprovalDecisions::class, class_uses_recursive($livewire), true)) {
            return $livewire->approvalDecisionScope()->allows($request);
        }

        return $user->can($permission) && (int) $request->requested_by !== (int) $user->getKey();
    }
}
