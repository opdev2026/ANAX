<?php

namespace App\Policies;

use App\Models\ReasonCode;
use App\Models\User;

class ReasonCodePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage_reason_codes');
    }

    public function view(User $user, ReasonCode $reasonCode): bool
    {
        return $user->can('manage_reason_codes');
    }

    public function create(User $user): bool
    {
        return $user->can('manage_reason_codes');
    }

    public function update(User $user, ReasonCode $reasonCode): bool
    {
        return $user->can('manage_reason_codes');
    }

    public function delete(User $user, ReasonCode $reasonCode): bool
    {
        return $user->can('manage_reason_codes');
    }
}
