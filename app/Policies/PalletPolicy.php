<?php

namespace App\Policies;

use App\Models\User;

class PalletPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_pallet');
    }

    public function view(User $user): bool
    {
        return $user->can('view_any_pallet');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user): bool
    {
        return $user->can('move_pallet');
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
