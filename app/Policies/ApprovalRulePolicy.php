<?php

namespace App\Policies;

use App\Models\ApprovalRule;
use App\Models\User;

class ApprovalRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage_approval_rules');
    }

    public function view(User $user, ApprovalRule $approvalRule): bool
    {
        return $user->can('manage_approval_rules');
    }

    /**
     * Rules are seeded one per approval key, so they are edited rather than created or deleted.
     */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ApprovalRule $approvalRule): bool
    {
        return $user->can('manage_approval_rules');
    }

    public function delete(User $user, ApprovalRule $approvalRule): bool
    {
        return false;
    }
}
