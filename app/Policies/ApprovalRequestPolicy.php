<?php

namespace App\Policies;

use App\Models\ApprovalRequest;
use App\Models\User;
use App\Services\Approvals\ApproverResolver;

class ApprovalRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_approval_request');
    }

    public function view(User $user, ApprovalRequest $approvalRequest): bool
    {
        return $user->can('view_approval_request');
    }

    /**
     * Approving or rejecting needs an eligible approver: permission, limit, delegation, and not the requester.
     */
    public function approve(User $user, ApprovalRequest $approvalRequest): bool
    {
        return app(ApproverResolver::class)->canDecide($approvalRequest, $user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ApprovalRequest $approvalRequest): bool
    {
        return false;
    }

    public function delete(User $user, ApprovalRequest $approvalRequest): bool
    {
        return false;
    }
}
