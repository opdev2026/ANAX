<?php

use App\Enums\LocationType;
use App\Enums\StockStatus;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\PurchaseOrder;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Purchasing\PurchaseOrderService;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../Purchasing/PurchasingFixtures.php';

/**
 * A sent purchase order for $cartons cartons (24 pieces each) at $unitCostCents per carton. The product is lot and
 * expiry tracked with a 30-day minimum shelf life. Returns the fixtures plus the order, its owner and the carton barcode.
 *
 * @param  array<string, mixed>  $productAttributes
 * @return array<string, mixed>
 */
function receivingSetup(array $productAttributes = [], float $cartons = 10, int $unitCostCents = 1200): array
{
    Mail::fake();

    $fixtures = purchasingFixtures();
    $fixtures['product']->forceFill([
        'is_lot_tracked' => true,
        'is_expiry_tracked' => true,
        'min_shelf_life_days' => 30,
        ...$productAttributes,
    ])->save();

    $owner = ownerUser();
    $service = app(PurchaseOrderService::class);
    $order = draftPurchaseOrder($fixtures, $owner, $cartons, $unitCostCents);
    $service->submit($owner, $order);
    $order = $service->send($owner, $order->refresh());

    $barcode = ProductBarcode::factory()->create([
        'product_unit_id' => $fixtures['carton']->getKey(),
        'barcode' => 'CTN'.fake()->unique()->numerify('########'),
    ]);

    return [...$fixtures, 'product' => $fixtures['product']->refresh(), 'po' => $order->refresh(), 'owner' => $owner, 'barcode' => $barcode->barcode];
}

/**
 * A storage bin in the warehouse that accepts available stock.
 *
 * @param  array<string, mixed>  $attributes
 */
function receivingBin(Warehouse $warehouse, array $attributes = []): Location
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
 * The on-hand quantity of a product at one location, optionally for one status.
 */
function productOnHandAt(Location $location, Product $product, ?StockStatus $status = null): float
{
    return (float) StockBalance::query()
        ->where('product_id', $product->getKey())
        ->where('location_id', $location->getKey())
        ->when($status !== null, fn ($query) => $query->where('status', $status->value))
        ->sum('qty_on_hand');
}

/**
 * The system location of a warehouse with the given type (RCV, QUA, DMG, RET).
 */
function systemLocationOf(Warehouse $warehouse, LocationType $type): Location
{
    return $warehouse->systemLocation($type);
}

/**
 * A user with a role, refreshed so permissions are current.
 */
function receivingUser(string $role = 'inventory'): User
{
    return userWithRole($role)->refresh();
}

/**
 * Order is kept for callers that need the PurchaseOrder type hint.
 */
function sentOrder(array $setup): PurchaseOrder
{
    return $setup['po'];
}
