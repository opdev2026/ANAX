<?php

namespace Database\Seeders;

use App\Enums\StockCountType;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryControl\StockCountService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;

/**
 * A scheduled cycle count for the default warehouse, created through StockCountService. Skipped when the warehouse, the
 * owner or any stock balance is missing, or when a count is already scheduled for it.
 */
class InventoryControlDemoSeeder extends Seeder
{
    public function run(StockCountService $counts): void
    {
        $warehouse = Warehouse::query()->default()->first();
        $owner = User::query()->where('email', 'owner@example.test')->first();

        if ($warehouse === null || $owner === null) {
            return;
        }

        $hasStock = StockBalance::query()
            ->where('qty_on_hand', '>', 0)
            ->whereHas('location', fn (Builder $location) => $location->where('warehouse_id', $warehouse->getKey()))
            ->exists();
        $alreadyScheduled = StockCount::query()
            ->where('warehouse_id', $warehouse->getKey())
            ->where('type', StockCountType::Cycle->value)
            ->exists();

        if (! $hasStock || $alreadyScheduled) {
            return;
        }

        $counts->schedule($owner, [
            'warehouse_id' => $warehouse->getKey(),
            'type' => StockCountType::Cycle,
            'scheduled_for' => now()->addDays(7)->toDateString(),
            'is_blind' => true,
            'freeze_movements' => false,
            'notes' => 'Demo cycle count',
        ]);
    }
}
