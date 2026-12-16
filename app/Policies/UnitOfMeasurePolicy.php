<?php

namespace App\Policies;

use App\Models\UnitOfMeasure;
use App\Models\User;

/**
 * Units of measure are a global list: owner only.
 */
class UnitOfMeasurePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage_units');
    }

    public function view(User $user, UnitOfMeasure $unitOfMeasure): bool
    {
        return $user->can('manage_units');
    }

    public function create(User $user): bool
    {
        return $user->can('manage_units');
    }

    public function update(User $user, UnitOfMeasure $unitOfMeasure): bool
    {
        return $user->can('manage_units');
    }

    public function delete(User $user, UnitOfMeasure $unitOfMeasure): bool
    {
        return false;
    }

    public function restore(User $user, UnitOfMeasure $unitOfMeasure): bool
    {
        return false;
    }

    public function forceDelete(User $user, UnitOfMeasure $unitOfMeasure): bool
    {
        return false;
    }
}
