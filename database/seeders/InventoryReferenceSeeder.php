<?php

namespace Database\Seeders;

use App\Models\Warehouse;
use App\Services\Inventory\WarehouseLayoutService;
use Illuminate\Database\Seeder;

/**
 * Reference data every install needs before stock can move: a default warehouse, its system locations, and the
 * lot and pallet number sequences. Idempotent, so the Phase 04 migration can run it on existing databases.
 */
class InventoryReferenceSeeder extends Seeder
{
    public function run(): void
    {
        (new DocumentSequenceSeeder)->run();

        if (! Warehouse::query()->exists()) {
            Warehouse::query()->create([
                'code' => 'MAIN',
                'name' => 'Main warehouse',
                'timezone' => 'America/Los_Angeles',
                'is_default' => true,
                'is_active' => true,
            ]);
        }

        if (! Warehouse::query()->default()->exists()) {
            Warehouse::query()->orderBy('id')->first()?->forceFill(['is_default' => true])->save();
        }

        $layout = app(WarehouseLayoutService::class);

        Warehouse::query()->each(fn (Warehouse $warehouse) => $layout->ensureSystemLocations($warehouse));
    }
}
