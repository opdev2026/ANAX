<?php

use App\Enums\LocationType;
use App\Enums\LotStage;
use App\Enums\MovementType;
use App\Enums\StockStatus;
use App\Enums\UnitCode;
use App\Exceptions\InsufficientStockException;
use App\Models\Customer;
use App\Models\Product;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Services\Inventory\AvailabilityService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\ReservationService;

beforeEach(function () {
    $this->owner = ownerUser();
    $this->warehouse = Warehouse::factory()->create();
    $this->bin = stockLocation($this->warehouse, ['type' => LocationType::PickFace, 'is_pick_face' => true]);
    $this->reservations = app(ReservationService::class);
    $this->availability = app(AvailabilityService::class);
    $this->demand = Customer::factory()->create();
});

it('reserves expiry-tracked stock first expiring first out', function () {
    $product = Product::factory()->active()->lotTracked()->create();
    $later = receiveStock($product, $this->bin, 10, 500, ['lot_number' => 'LATE', 'expires_on' => now()->addDays(200)->toDateString()]);
    $sooner = receiveStock($product, $this->bin, 10, 500, ['lot_number' => 'SOON', 'expires_on' => now()->addDays(60)->toDateString()]);

    $reserved = $this->reservations->reserve($this->demand, $product, 6);

    expect($reserved)->toHaveCount(1)
        ->and($reserved->first()->lot_id)->toBe($sooner->lot_id)
        ->and((float) $reserved->first()->qty)->toBe(6.0)
        ->and($later->lot_id)->not->toBe($sooner->lot_id);
});

it('reserves other stock first in first out by receipt date', function () {
    $product = Product::factory()->active()->create();
    $older = receiveStock($product, $this->bin, 4, 500, ['occurred_at' => now()->subDays(10)]);
    receiveStock($product, $this->bin, 10, 500, ['occurred_at' => now()->subDay()]);

    $reserved = $this->reservations->reserve($this->demand, $product, 3);

    expect($reserved->first()->lot_id)->toBe($older->lot_id);
});

it('spreads a reservation over lots when one lot cannot cover it', function () {
    $product = Product::factory()->active()->lotTracked()->create();
    receiveStock($product, $this->bin, 4, 500, ['lot_number' => 'A', 'expires_on' => now()->addDays(40)->toDateString()]);
    receiveStock($product, $this->bin, 10, 500, ['lot_number' => 'B', 'expires_on' => now()->addDays(90)->toDateString()]);

    $reserved = $this->reservations->reserve($this->demand, $product, 7);

    expect($reserved)->toHaveCount(2)
        ->and($reserved->sum(fn (StockReservation $reservation) => (float) $reservation->qty))->toBe(7.0);
});

it('skips lots that expire before the customer minimum shelf life', function () {
    $product = Product::factory()->active()->lotTracked()->create();
    $short = receiveStock($product, $this->bin, 10, 500, ['lot_number' => 'SHORT', 'expires_on' => now()->addDays(20)->toDateString()]);
    $long = receiveStock($product, $this->bin, 10, 500, ['lot_number' => 'LONG', 'expires_on' => now()->addDays(120)->toDateString()]);

    $reserved = $this->reservations->reserve($this->demand, $product, 5, ['min_shelf_life_days' => 60]);

    expect($reserved->first()->lot_id)->toBe($long->lot_id)
        ->and($short->lot_id)->not->toBe($reserved->first()->lot_id);
});

it('never reserves or counts expired, on-hold, quarantined or damaged stock', function () {
    $product = Product::factory()->active()->create();
    $holdLot = receiveStock($product, $this->bin, 5);
    app(InventoryService::class)->placeLotOnHold(userWithRole('manager'), $holdLot->lot()->first(), 'Recall check');

    $quarantine = stockLocation($this->warehouse, ['type' => LocationType::Quarantine, 'allowed_status' => StockStatus::Quarantine]);
    $quarantined = receiveStock($product, $this->bin, 4);
    app(InventoryService::class)->transfer($this->owner, $quarantined->lot()->first(), $this->bin, $quarantine, 4, ['status' => StockStatus::Available, 'to_status' => StockStatus::Quarantine]);

    receiveStock($product, $this->bin, 4);

    $expiring = receiveStock($product, $this->bin, 3, 500, ['lot_number' => 'PAST', 'expires_on' => now()->addDays(3)->toDateString()]);
    $expiring->lot()->first()->forceFill(['expires_on' => now()->subDay()->toDateString(), 'stage' => LotStage::Expired])->save();

    expect($this->availability->availableQuantity($product))->toBe(4.0);

    expect(fn () => $this->reservations->reserve($this->demand, $product, 5))->toThrow(InsufficientStockException::class);
});

it('excludes stock in frozen locations and in non-sellable location types from availability', function () {
    $product = Product::factory()->active()->create();
    receiveStock($product, $this->bin, 10);
    $receiving = stockLocation($this->warehouse, ['type' => LocationType::Receiving]);
    receiveStock($product, $receiving, 6);

    expect($this->availability->availableQuantity($product))->toBe(10.0);

    $this->bin->forceFill(['is_frozen' => true])->save();

    expect($this->availability->availableQuantity($product))->toBe(0.0);
});

it('releases reservations and frees the quantity again', function () {
    $product = Product::factory()->active()->create();
    receiveStock($product, $this->bin, 10);

    $this->reservations->reserve($this->demand, $product, 6);
    expect($this->availability->availableQuantity($product))->toBe(4.0);

    expect($this->reservations->release($this->demand))->toBe(1)
        ->and($this->availability->availableQuantity($product))->toBe(10.0)
        ->and(StockReservation::query()->where('status', StockReservation::STATUS_RELEASED)->count())->toBe(1);
});

it('consumes reservations into pick movements and lowers on hand', function () {
    $product = Product::factory()->active()->create();
    $receipt = receiveStock($product, $this->bin, 10);

    $this->reservations->reserve($this->demand, $product, 6);
    $movements = $this->reservations->consume($this->demand, $this->owner);

    expect($movements)->toHaveCount(1)
        ->and($movements->first()->type)->toBe(MovementType::Pick)
        ->and((float) $movements->first()->qty)->toBe(6.0)
        ->and(StockReservation::query()->where('status', StockReservation::STATUS_CONSUMED)->count())->toBe(1)
        ->and((float) $this->availability->availableQuantity($product))->toBe(4.0)
        ->and($receipt->lot()->first())->not->toBeNull();
});

it('refuses a reservation larger than the sellable quantity', function () {
    $product = Product::factory()->active()->create();
    receiveStock($product, $this->bin, 5);

    expect(fn () => $this->reservations->reserve($this->demand, $product, 6))
        ->toThrow(InsufficientStockException::class, 'Only 5 units are available');

    expect(StockReservation::query()->count())->toBe(0);
});

it('reallocates a reservation to a new quantity', function () {
    $product = Product::factory()->active()->create();
    receiveStock($product, $this->bin, 10);

    $this->reservations->reserve($this->demand, $product, 2);
    $this->reservations->reallocate($this->demand, $product, 7);

    expect($this->availability->availableQuantity($product))->toBe(3.0);
});

it('answers available in whole units of a case', function () {
    $product = Product::factory()->active()->withUnits()->create();
    $carton = $product->unitFor(UnitCode::Carton);
    receiveStock($product, $this->bin, 50);

    expect($this->availability->availableInUnit($product, $carton))->toBe(2);
});
