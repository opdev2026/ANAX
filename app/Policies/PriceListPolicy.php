<?php

namespace App\Policies;

use App\Models\PriceList;
use App\Models\User;

/**
 * Price lists are never deleted: retire them with is_active instead, so history stays intact.
 */
class PriceListPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view_any_price_list');
    }

    public function view(User $user, PriceList $priceList): bool
    {
        return $user->can('view_price_list');
    }

    public function create(User $user): bool
    {
        return $user->can('create_price_list');
    }

    public function update(User $user, PriceList $priceList): bool
    {
        return $user->can('update_price_list');
    }

    public function delete(User $user, PriceList $priceList): bool
    {
        return false;
    }

    public function restore(User $user, PriceList $priceList): bool
    {
        return false;
    }

    public function forceDelete(User $user, PriceList $priceList): bool
    {
        return false;
    }
}
