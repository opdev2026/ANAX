<?php

namespace App\Services\Inventory;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Warehouse master data. Exactly one warehouse is the default: the first one created becomes it, and setting another
 * as default clears the flag on the rest.
 */
class WarehouseService
{
    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     */
    public function create(User $actor, array $attributes): Warehouse
    {
        Gate::forUser($actor)->authorize('create', Warehouse::class);

        return DB::transaction(function () use ($attributes): Warehouse {
            $hasDefault = Warehouse::query()->default()->exists();

            $warehouse = Warehouse::query()->create([
                ...Arr::except($attributes, ['is_default']),
                'is_active' => (bool) ($attributes['is_active'] ?? true),
                'is_default' => ! $hasDefault || (bool) ($attributes['is_default'] ?? false),
            ]);

            if ($warehouse->is_default) {
                $this->clearOtherDefaults($warehouse);
            }

            return $warehouse;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     */
    public function update(User $actor, Warehouse $warehouse, array $attributes): Warehouse
    {
        Gate::forUser($actor)->authorize('update', $warehouse);

        return DB::transaction(function () use ($warehouse, $attributes): Warehouse {
            $warehouse->fill(Arr::except($attributes, ['code', 'is_default']))->save();

            if (array_key_exists('is_default', $attributes) && (bool) $attributes['is_default']) {
                $warehouse->forceFill(['is_default' => true])->save();
                $this->clearOtherDefaults($warehouse);
            }

            return $warehouse;
        });
    }

    private function clearOtherDefaults(Warehouse $warehouse): void
    {
        Warehouse::query()
            ->where('id', '!=', $warehouse->getKey())
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }
}
