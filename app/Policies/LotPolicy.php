<?php

namespace App\Policies;

use App\Models\User;

class LotPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_lot');
    }

    public function view(User $user): bool
    {
        return $user->can('view_lot');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user): bool
    {
        return $user->can('correct_lot_expiry');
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
