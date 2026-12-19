<?php

namespace Database\Seeders;

use App\Enums\LocationType;
use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Zone;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\WarehouseLayoutService;
use Illuminate\Database\Seeder;

/**
 * A small realistic warehouse for development: a fast-pick zone and a bulk zone with bins, and a few products
 * received through InventoryService. Skipped when the default warehouse already has zones or no product exists.
 */
class InventoryDemoSeeder extends Seeder
{
    public function run(): void
    {
        $warehouse = Warehouse::query()->default()->first();
        $owner = User::query()->where('email', 'owner@example.test')->first();

        if ($warehouse === null || $owner === null || Zone::query()->where('warehouse_id', $warehouse->getKey())->exists()) {
            return;
        }

        $layout = app(WarehouseLayoutService::class);

        $fastPick = Zone::query()->create(['warehouse_id' => $warehouse->getKey(), 'code' => 'A', 'name' => 'Fast pick', 'type' => LocationType::PickFace]);
        $bulk = Zone::query()->create(['warehouse_id' => $warehouse->getKey(), 'code' => 'B', 'name' => 'Bulk', 'type' => LocationType::Bulk]);

        $layout->generateLocations($owner, $warehouse, [
            'zone_id' => $fastPick->getKey(),
            'aisle_from' => 'A',
            'aisle_to' => 'A',
            'rack_from' => '1',
            'rack_to' => '2',
            'level_from' => '1',
            'level_to' => '1',
            'bin_from' => '1',
            'bin_to' => '3',
            'type' => LocationType::PickFace,
            'is_pick_face' => true,
        ]);

        $layout->generateLocations($owner, $warehouse, [
            'zone_id' => $bulk->getKey(),
            'aisle_from' => 'B',
            'aisle_to' => 'B',
            'rack_from' => '1',
            'rack_to' => '1',
            'level_from' => '1',
            'level_to' => '2',
            'bin_from' => '1',
            'bin_to' => '2',
            'type' => LocationType::Bulk,
        ]);

        $bin = Location::query()->where('warehouse_id', $warehouse->getKey())->where('code', 'A-01-01-01')->first();

        if ($bin === null) {
            return;
        }

        $inventory = app(InventoryService::class);

        Product::query()
            ->where('status', 'active')
            ->orderBy('id')
            ->limit(3)
            ->get()
            ->each(function (Product $product) use ($inventory, $owner, $bin): void {
                $attributes = $product->is_expiry_tracked
                    ? ['expires_on' => now()->addMonths(6)->toDateString(), 'lot_number' => 'DEMO-'.$product->getKey()]
                    : [];

                $inventory->receive($owner, $product, $bin, 48, (int) ($product->standard_cost_cents ?? 500), [
                    ...$attributes,
                    'notes' => 'Demo opening stock',
                ]);
            });
    }
}
