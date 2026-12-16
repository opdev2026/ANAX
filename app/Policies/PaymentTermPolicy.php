<?php

namespace App\Policies;

use App\Models\PaymentTerm;
use App\Models\User;

class PaymentTermPolicy
{
    /**
     * Anyone who picks payment terms on a customer or vendor may read the list.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_customer') || $user->can('view_any_vendor') || $user->can('manage_payment_terms');
    }

    public function view(User $user, PaymentTerm $paymentTerm): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('manage_payment_terms');
    }

    public function update(User $user, PaymentTerm $paymentTerm): bool
    {
        return $user->can('manage_payment_terms');
    }

    public function delete(User $user, PaymentTerm $paymentTerm): bool
    {
        return $user->can('manage_payment_terms');
    }

    public function restore(User $user, PaymentTerm $paymentTerm): bool
    {
        return false;
    }

    public function forceDelete(User $user, PaymentTerm $paymentTerm): bool
    {
        return false;
    }
}
