<?php

namespace App\Policies;

use App\Models\ApprovalDelegation;
use App\Models\User;

class ApprovalDelegationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('create_approval_delegation') || $user->can('manage_approval_delegations');
    }

    public function view(User $user, ApprovalDelegation $delegation): bool
    {
        return $user->can('manage_approval_delegations') || $delegation->delegator_id === $user->getKey();
    }

    public function create(User $user): bool
    {
        return $user->can('create_approval_delegation') || $user->can('manage_approval_delegations');
    }

    public function update(User $user, ApprovalDelegation $delegation): bool
    {
        return $user->can('manage_approval_delegations') || $delegation->delegator_id === $user->getKey();
    }

    public function delete(User $user, ApprovalDelegation $delegation): bool
    {
        return $this->update($user, $delegation);
    }
}
