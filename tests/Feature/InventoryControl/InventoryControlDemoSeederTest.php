<?php

use App\Enums\StockCountType;
use App\Models\StockCount;
use App\Models\Warehouse;
use Database\Seeders\InventoryControlDemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

require_once __DIR__.'/InventoryControlFixtures.php';

beforeEach(function (): void {
    icReferenceData();
    $this->seed(RolesAndPermissionsSeeder::class);
    userWithRole('owner', ['email' => 'owner@example.test']);
});

it('schedules one demo cycle count for the default warehouse when it holds stock, and running again adds none', function (): void {
    Warehouse::query()->update(['is_default' => false]);
    $warehouse = Warehouse::factory()->default()->create();
    icReceive(icProduct(), icBin($warehouse), 10, 300);

    $this->seed(InventoryControlDemoSeeder::class);
    $this->seed(InventoryControlDemoSeeder::class);

    expect(StockCount::query()->where('warehouse_id', $warehouse->getKey())->where('type', StockCountType::Cycle)->count())->toBe(1);
});

it('skips the demo count when the default warehouse holds no stock', function (): void {
    Warehouse::query()->update(['is_default' => false]);
    Warehouse::factory()->default()->create();

    $this->seed(InventoryControlDemoSeeder::class);

    expect(StockCount::query()->count())->toBe(0);
});
