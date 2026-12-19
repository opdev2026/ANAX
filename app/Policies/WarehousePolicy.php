<?php

namespace App\Policies;

use App\Models\User;

class WarehousePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_warehouse');
    }

    public function view(User $user): bool
    {
        return $user->can('view_any_warehouse');
    }

    public function create(User $user): bool
    {
        return $user->can('create_warehouse');
    }

    public function update(User $user): bool
    {
        return $user->can('update_warehouse');
    }

    public function delete(User $user): bool
    {
        return false;
    }

    public function restore(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user): bool
    {
        return false;
    }
}
