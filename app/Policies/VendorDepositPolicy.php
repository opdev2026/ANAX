<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VendorDeposit;

class VendorDepositPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_vendor_deposit');
    }

    public function view(User $user, VendorDeposit $vendorDeposit): bool
    {
        return $user->can('view_any_vendor_deposit');
    }

    public function create(User $user): bool
    {
        return $user->can('create_vendor_deposit');
    }

    public function update(User $user, VendorDeposit $vendorDeposit): bool
    {
        return false;
    }

    public function delete(User $user, VendorDeposit $vendorDeposit): bool
    {
        return false;
    }

    public function restore(User $user, VendorDeposit $vendorDeposit): bool
    {
        return false;
    }

    public function forceDelete(User $user, VendorDeposit $vendorDeposit): bool
    {
        return false;
    }
}
