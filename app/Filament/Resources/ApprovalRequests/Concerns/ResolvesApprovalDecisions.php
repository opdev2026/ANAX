<?php

namespace App\Filament\Resources\ApprovalRequests\Concerns;

use App\Models\User;
use App\Services\Approvals\ApproverDecisionScope;
use App\Services\Approvals\ApproverResolver;

/**
 * Resolves the signed-in user's approval scope once per Livewire request, so the table's
 * Approve/Reject visibility and the "Awaiting me" filter add no per-row queries.
 *
 * Protected state is not persisted by Livewire, so every request starts from fresh data.
 */
trait ResolvesApprovalDecisions
{
    protected ?ApproverDecisionScope $approvalDecisionScope = null;

    public function approvalDecisionScope(): ApproverDecisionScope
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return new ApproverDecisionScope(0, [], []);
        }

        return $this->approvalDecisionScope ??= app(ApproverResolver::class)->decisionScopeFor($user);
    }
}
