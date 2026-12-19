<?php

namespace App\Services\Inventory;

use App\Models\Location;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Creates, edits and freezes storage locations. Freezing blocks new stock from entering the location; it does not
 * touch stock already there.
 */
class LocationService
{
    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     */
    public function create(User $user, array $attributes): Location
    {
        Gate::forUser($user)->authorize('create_location');

        return Location::query()->create($attributes);
    }

    /**
     * Identity fields (warehouse, code, barcode, system flag, frozen flag) are never changed here.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     */
    public function update(User $user, Location $location, array $attributes): Location
    {
        Gate::forUser($user)->authorize('update_location');

        $location->fill(collect($attributes)->except(['warehouse_id', 'code', 'barcode', 'is_system', 'is_frozen'])->all())->save();

        return $location;
    }

    /**
     * @throws AuthorizationException
     */
    public function setFrozen(User $user, Location $location, bool $frozen): Location
    {
        Gate::forUser($user)->authorize('freeze_location');

        $location->forceFill(['is_frozen' => $frozen])->save();

        return $location;
    }
}
