<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

/**
 * Sellers without scope_all_customers see and change only the customers assigned to them.
 */
class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_customer');
    }

    public function view(User $user, Customer $customer): bool
    {
        return $user->can('view_customer') && $this->isVisibleTo($user, $customer);
    }

    public function create(User $user): bool
    {
        return $user->can('create_customer');
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->can('update_customer') && $this->isVisibleTo($user, $customer);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->can('update_customer') && $this->isVisibleTo($user, $customer);
    }

    public function merge(User $user): bool
    {
        return $user->can('merge_customer');
    }

    /**
     * Credit limit and payment terms are owner-only (edit_customer_credit). Sellers never reach this.
     */
    public function updateCredit(User $user, Customer $customer): bool
    {
        return $user->can('edit_customer_credit');
    }

    public function restore(User $user, Customer $customer): bool
    {
        return false;
    }

    public function forceDelete(User $user, Customer $customer): bool
    {
        return false;
    }

    public function isVisibleTo(User $user, Customer $customer): bool
    {
        return $user->can('scope_all_customers') || (int) $customer->assigned_seller_id === $user->getKey();
    }
}
