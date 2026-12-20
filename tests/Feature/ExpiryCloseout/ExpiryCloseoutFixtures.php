<?php

use App\Enums\LocationType;
use App\Models\Category;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\WarehouseLayoutService;
use App\Support\Permissions\PermissionRegistry;
use Database\Seeders\ExpiryCloseoutReferenceSeeder;

require_once __DIR__.'/../InventoryControl/InventoryControlFixtures.php';

/**
 * Seeds the Phase 08 reference data (permissions, NRV rule and limit, document prefixes, default markdowns) as the
 * migration does, plus the Phase 07 data the stock paths depend on.
 */
function ecReferenceData(): void
{
    icReferenceData();
    (new ExpiryCloseoutReferenceSeeder)->run(app(PermissionRegistry::class));
}

/**
 * A warehouse with its system locations (EXP included).
 */
function ecWarehouse(): Warehouse
{
    $warehouse = Warehouse::factory()->create();
    app(WarehouseLayoutService::class)->ensureSystemLocations($warehouse);

    return $warehouse;
}

/**
 * The EXP location of a warehouse.
 */
function ecExpLocation(Warehouse $warehouse): Location
{
    return Location::query()->where('warehouse_id', $warehouse->getKey())->where('type', LocationType::Expired->value)->firstOrFail();
}

/**
 * A lot-tracked, expiry-tracked product, optionally in a category.
 *
 * @param  array<string, mixed>  $attributes
 */
function ecDatedProduct(array $attributes = []): Product
{
    return icProduct(['is_expiry_tracked' => true, ...$attributes]);
}

/**
 * Receives a dated lot that expires in the given number of days. Returns the lot.
 */
function ecDatedLot(Product $product, Location $bin, float $qty, int $daysToExpiry, int $unitCostCents = 500): Lot
{
    $movement = icReceive($product, $bin, $qty, $unitCostCents, [
        'expires_on' => now()->addDays($daysToExpiry)->toDateString(),
    ]);

    return Lot::query()->findOrFail($movement->lot_id);
}

/**
 * Moves a lot's expiry date so that it has $daysToExpiry left today (simulates the passing of days).
 */
function ecSetDaysLeft(Lot $lot, int $daysToExpiry): void
{
    Lot::query()->whereKey($lot->getKey())->update(['expires_on' => now()->addDays($daysToExpiry)->toDateString()]);
}

/**
 * A category with its own expiry thresholds.
 */
function ecCategory(int $shortDatedDays, int $closeoutDays): Category
{
    return Category::factory()->create([
        'expiry_short_dated_days' => $shortDatedDays,
        'expiry_closeout_days' => $closeoutDays,
    ]);
}
