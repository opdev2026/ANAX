<?php

use App\Enums\LocationType;
use App\Enums\StockStatus;
use App\Enums\UnitCode;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ReasonCode;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Permissions\PermissionRegistry;
use Database\Factories\UnitOfMeasureFactory;
use Database\Seeders\InventoryControlReferenceSeeder;

/**
 * Seeds the Phase 07 reference data (reason codes, approval rules, counters, permissions) the way the migration does.
 */
function icReferenceData(): void
{
    (new InventoryControlReferenceSeeder)->run(app(PermissionRegistry::class));
}

/**
 * A storage bin that accepts available stock.
 *
 * @param  array<string, mixed>  $attributes
 */
function icBin(Warehouse $warehouse, array $attributes = []): Location
{
    return Location::factory()->create([
        'warehouse_id' => $warehouse->getKey(),
        'type' => LocationType::Storage,
        'allowed_status' => StockStatus::Available,
        'is_active' => true,
        'is_frozen' => false,
        'is_system' => false,
        ...$attributes,
    ]);
}

/**
 * A lot-tracked product with two units would be overkill here: a single base unit is enough for stock control.
 *
 * @param  array<string, mixed>  $attributes
 */
function icProduct(array $attributes = []): Product
{
    return Product::factory()->create([
        'is_lot_tracked' => true,
        'is_expiry_tracked' => false,
        ...$attributes,
    ]);
}

/**
 * A reason code of a type and code, seeded by icReferenceData().
 */
function icReason(string $code, string $type = 'adjustment'): ReasonCode
{
    return ReasonCode::query()->where('type', $type)->where('code', $code)->firstOrFail();
}

/**
 * Quantity on hand in a bin for a product across its lots.
 */
function icOnHand(Location $location, Product $product, StockStatus $status = StockStatus::Available): float
{
    return (float) StockBalance::query()
        ->where('location_id', $location->getKey())
        ->where('product_id', $product->getKey())
        ->where('status', $status->value)
        ->sum('qty_on_hand');
}

/**
 * A user holding a role, refreshed so permissions are current.
 */
function icUser(string $role): User
{
    return userWithRole($role)->refresh();
}

/**
 * Receives stock for a lot-tracked product under a fresh vendor lot number.
 */
function icReceive(Product $product, Location $location, float $qty, int $unitCostCents = 500, array $attributes = []): StockMovement
{
    return receiveStock($product, $location, $qty, $unitCostCents, [
        'lot_number' => 'LOT-'.fake()->unique()->numerify('######'),
        ...$attributes,
    ]);
}

/**
 * Piece (base) and carton units for a product. A carton holds $cartonFactor pieces.
 *
 * @return array{piece: ProductUnit, carton: ProductUnit}
 */
function icUnits(Product $product, int $cartonFactor = 12): array
{
    return [
        'piece' => ProductUnit::factory()->create([
            'product_id' => $product->getKey(),
            'unit_of_measure_id' => UnitOfMeasureFactory::ensure(UnitCode::Piece)->getKey(),
            'factor' => 1,
        ]),
        'carton' => ProductUnit::factory()->create([
            'product_id' => $product->getKey(),
            'unit_of_measure_id' => UnitOfMeasureFactory::ensure(UnitCode::Carton)->getKey(),
            'factor' => $cartonFactor,
        ]),
    ];
}
