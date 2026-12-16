<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vendor;

class VendorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_vendor');
    }

    public function view(User $user, Vendor $vendor): bool
    {
        return $user->can('view_vendor');
    }

    public function create(User $user): bool
    {
        return $user->can('create_vendor');
    }

    public function update(User $user, Vendor $vendor): bool
    {
        return $user->can('update_vendor');
    }

    public function delete(User $user, Vendor $vendor): bool
    {
        return $user->can('update_vendor');
    }

    public function restore(User $user, Vendor $vendor): bool
    {
        return false;
    }

    public function forceDelete(User $user, Vendor $vendor): bool
    {
        return false;
    }
}
