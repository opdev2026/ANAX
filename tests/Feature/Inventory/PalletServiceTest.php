<?php

use App\Enums\LocationType;
use App\Enums\PalletStatus;
use App\Enums\StockStatus;
use App\Models\Pallet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryException;
use App\Services\Inventory\PalletService;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->owner = ownerUser();
    $this->warehouse = Warehouse::factory()->create();
    $this->source = stockLocation($this->warehouse, ['type' => LocationType::Storage]);
    $this->destination = stockLocation($this->warehouse, ['type' => LocationType::Storage]);
    $this->pallets = app(PalletService::class);
});

it('moves every balance on a pallet with one movement batch', function () {
    $pallet = Pallet::factory()->create(['warehouse_id' => $this->warehouse->getKey(), 'location_id' => $this->source->getKey()]);
    $first = Product::factory()->active()->create();
    $second = Product::factory()->active()->create();
    $firstReceipt = receiveStock($first, $this->source, 6, 500, ['pallet' => $pallet]);
    $secondReceipt = receiveStock($second, $this->source, 4, 500, ['pallet' => $pallet]);

    $batch = $this->pallets->moveWhole($this->owner, $pallet->refresh(), $this->destination);

    $movements = StockMovement::query()->where('batch_uuid', $batch)->get();

    expect($movements)->toHaveCount(2)
        ->and($movements->pluck('to_location_id')->unique()->all())->toBe([$this->destination->getKey()])
        ->and($pallet->refresh()->location_id)->toBe($this->destination->getKey())
        ->and(StockBalance::query()->where('location_id', $this->destination->getKey())->where('pallet_id', $pallet->getKey())->sum('qty_on_hand'))->toEqual(10)
        ->and(StockBalance::query()->where('location_id', $this->source->getKey())->sum('qty_on_hand'))->toEqual(0)
        ->and($firstReceipt->lot_id)->not->toBe($secondReceipt->lot_id);
});

it('dissolves a pallet into loose stock in the same location', function () {
    $pallet = Pallet::factory()->create(['warehouse_id' => $this->warehouse->getKey(), 'location_id' => $this->source->getKey()]);
    $product = Product::factory()->active()->create();
    $receipt = receiveStock($product, $this->source, 9, 500, ['pallet' => $pallet]);

    $moved = $this->pallets->dissolve($this->owner, $pallet->refresh());

    expect($moved)->toBe(1)
        ->and($pallet->refresh()->status)->toBe(PalletStatus::Dissolved)
        ->and($pallet->location_id)->toBeNull()
        ->and((float) StockBalance::query()->where('lot_id', $receipt->lot_id)->whereNull('pallet_id')->where('location_id', $this->source->getKey())->sum('qty_on_hand'))->toBe(9.0);
});

it('refuses to move a dissolved pallet', function () {
    $pallet = Pallet::factory()->dissolved()->create(['warehouse_id' => $this->warehouse->getKey()]);

    expect(fn () => $this->pallets->moveWhole($this->owner, $pallet, $this->destination))
        ->toThrow(InventoryException::class, 'cannot be moved');
});

it('needs move_pallet to move a pallet', function () {
    $pallet = Pallet::factory()->create(['warehouse_id' => $this->warehouse->getKey(), 'location_id' => $this->source->getKey()]);

    expect(fn () => $this->pallets->moveWhole(userWithRole('cashier'), $pallet, $this->destination))
        ->toThrow(AuthorizationException::class);
});

it('does not move a pallet into a frozen location', function () {
    $pallet = Pallet::factory()->create(['warehouse_id' => $this->warehouse->getKey(), 'location_id' => $this->source->getKey()]);
    receiveStock(Product::factory()->active()->create(), $this->source, 3, 500, ['pallet' => $pallet]);
    $frozen = stockLocation($this->warehouse, ['is_frozen' => true]);

    expect(fn () => $this->pallets->moveWhole($this->owner, $pallet->refresh(), $frozen))
        ->toThrow(InventoryException::class, 'is frozen');

    expect((float) StockBalance::query()->where('pallet_id', $pallet->getKey())->where('location_id', $this->source->getKey())->sum('qty_on_hand'))->toBe(3.0)
        ->and(StockBalance::query()->where('status', StockStatus::Available->value)->count())->toBeGreaterThan(0);
});
