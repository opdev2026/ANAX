<?php

namespace App\Policies;

use App\Models\DistributionAgreement;
use App\Models\User;

class DistributionAgreementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_distribution_agreement');
    }

    public function view(User $user, DistributionAgreement $agreement): bool
    {
        return $user->can('view_distribution_agreement');
    }

    public function create(User $user): bool
    {
        return $user->can('create_distribution_agreement');
    }

    public function update(User $user, DistributionAgreement $agreement): bool
    {
        return $user->can('update_distribution_agreement');
    }

    public function delete(User $user, DistributionAgreement $agreement): bool
    {
        return $user->can('update_distribution_agreement');
    }

    public function restore(User $user, DistributionAgreement $agreement): bool
    {
        return false;
    }

    public function forceDelete(User $user, DistributionAgreement $agreement): bool
    {
        return false;
    }
}
