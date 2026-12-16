<?php

namespace App\Policies;

use App\Models\CreditRequest;
use App\Models\User;

class CreditRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_customer');
    }

    public function view(User $user, CreditRequest $creditRequest): bool
    {
        return $user->can('view_any_customer')
            && ($user->can('scope_all_customers') || (int) $creditRequest->requested_by === $user->getKey());
    }

    public function create(User $user): bool
    {
        return $user->can('create_credit_request');
    }

    /**
     * Owner only: the grant is also an approval rule (approve_credit_terms_grant).
     */
    public function approve(User $user, CreditRequest $creditRequest): bool
    {
        return $user->can('approve_credit_terms_grant');
    }

    public function reject(User $user, CreditRequest $creditRequest): bool
    {
        return $user->can('approve_credit_terms_grant');
    }

    public function update(User $user, CreditRequest $creditRequest): bool
    {
        return false;
    }

    public function delete(User $user, CreditRequest $creditRequest): bool
    {
        return false;
    }
}
