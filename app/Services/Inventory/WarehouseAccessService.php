<?php

namespace App\Services\Inventory;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Data scope for warehouse records: users with scope_all_warehouses see every warehouse, everyone else only their
 * home warehouse.
 */
class WarehouseAccessService
{
    /**
     * @return list<int>|null Null when the user sees every warehouse.
     */
    public function visibleWarehouseIds(User $user): ?array
    {
        if ($user->can('scope_all_warehouses')) {
            return null;
        }

        return $user->home_warehouse_id === null ? [] : [(int) $user->home_warehouse_id];
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scopeToVisibleWarehouses(Builder $query, User $user, string $column = 'warehouse_id'): Builder
    {
        $warehouseIds = $this->visibleWarehouseIds($user);

        return $warehouseIds === null ? $query : $query->whereIn($column, $warehouseIds);
    }
}
