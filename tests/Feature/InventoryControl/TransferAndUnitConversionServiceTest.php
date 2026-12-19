<?php

use App\Enums\LocationType;
use App\Enums\MovementType;
use App\Enums\TransferState;
use App\Enums\TransferType;
use App\Enums\UnitConversionType;
use App\Events\TransferVarianceRecorded;
use App\Models\Lot;
use App\Models\Pallet;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\TransferLine;
use App\Models\UnitConversion;
use App\Models\Warehouse;
use App\Services\Approvals\ApprovalService;
use App\Services\InventoryControl\InventoryControlException;
use App\Services\InventoryControl\TransferService;
use App\Services\InventoryControl\UnitConversionService;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/InventoryControlFixtures.php';

beforeEach(function (): void {
    icReferenceData();

    $this->warehouse = Warehouse::factory()->create();
    $this->otherWarehouse = Warehouse::factory()->create();
    $this->bin = icBin($this->warehouse);
    $this->destinationBin = icBin($this->warehouse);
    $this->remoteBin = icBin($this->otherWarehouse);
    $this->product = icProduct();
    $this->owner = ownerUser();
    $this->manager = icUser('manager');
    $this->inventory = icUser('inventory');
    $this->transfers = app(TransferService::class);
    $this->conversions = app(UnitConversionService::class);

    icReceive($this->product, $this->bin, 100, 500);
    $this->lot = Lot::query()->where('product_id', $this->product->getKey())->firstOrFail();
});

it('moves stock bin to bin immediately on shipping a bin transfer', function (): void {
    $transfer = $this->transfers->create($this->inventory, [
        'type' => TransferType::BinToBin,
        'from_warehouse_id' => $this->warehouse->getKey(),
    ]);
    TransferLine::query()->create([
        'transfer_id' => $transfer->getKey(),
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'from_location_id' => $this->bin->getKey(),
        'to_location_id' => $this->destinationBin->getKey(),
        'qty_sent' => 30,
    ]);

    $this->transfers->ship($this->inventory, $transfer->refresh());

    expect($transfer->refresh()->state)->toBe(TransferState::Completed)
        ->and(icOnHand($this->destinationBin, $this->product))->toEqualWithDelta(30.0, 0.0001)
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta(70.0, 0.0001);
});

it('holds warehouse-to-warehouse stock in transit and records a shortfall on receipt', function (): void {
    Event::fake([TransferVarianceRecorded::class]);
    $transfer = $this->transfers->create($this->inventory, [
        'type' => TransferType::WarehouseToWarehouse,
        'from_warehouse_id' => $this->warehouse->getKey(),
        'to_warehouse_id' => $this->otherWarehouse->getKey(),
    ]);
    $line = TransferLine::query()->create([
        'transfer_id' => $transfer->getKey(),
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'from_location_id' => $this->bin->getKey(),
        'qty_sent' => 40,
    ]);

    $this->transfers->ship($this->inventory, $transfer->refresh());

    $transit = $this->otherWarehouse->systemLocation(LocationType::InTransit);
    expect($transfer->refresh()->state)->toBe(TransferState::InTransit)
        ->and(icOnHand($transit, $this->product))->toEqualWithDelta(40.0, 0.0001);

    $this->transfers->receive($this->inventory, $transfer->refresh(), [
        $line->getKey() => ['qty' => 35, 'to_location_id' => $this->remoteBin->getKey()],
    ]);

    expect($transfer->refresh()->state)->toBe(TransferState::Received)
        ->and(icOnHand($this->remoteBin, $this->product))->toEqualWithDelta(35.0, 0.0001)
        ->and(icOnHand($transit, $this->product))->toEqualWithDelta(5.0, 0.0001)
        ->and($line->refresh()->variance_qty)->toEqualWithDelta(5.0, 0.0001);

    Event::assertDispatched(TransferVarianceRecorded::class);
});

it('writes a transfer shortfall off through an approved adjustment on the transit location', function (): void {
    $transfer = $this->transfers->create($this->inventory, [
        'type' => TransferType::WarehouseToWarehouse,
        'from_warehouse_id' => $this->warehouse->getKey(),
        'to_warehouse_id' => $this->otherWarehouse->getKey(),
    ]);
    $line = TransferLine::query()->create([
        'transfer_id' => $transfer->getKey(),
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'from_location_id' => $this->bin->getKey(),
        'qty_sent' => 40,
    ]);
    $this->transfers->ship($this->inventory, $transfer->refresh());
    $this->transfers->receive($this->inventory, $transfer->refresh(), [
        $line->getKey() => ['qty' => 35, 'to_location_id' => $this->remoteBin->getKey()],
    ]);

    $adjustment = $this->transfers->writeOffVariance($this->manager, $line->refresh(), icReason('THEFT'), 'Lost in transit');
    $transit = $this->otherWarehouse->systemLocation(LocationType::InTransit);

    expect(icOnHand($transit, $this->product))->toEqualWithDelta(5.0, 0.0001);

    app(ApprovalService::class)->approve($adjustment->pendingApproval(), $this->owner);

    expect(icOnHand($transit, $this->product))->toEqualWithDelta(0.0, 0.0001)
        ->and($transfer->refresh()->state)->toBe(TransferState::Completed);
});

it('refuses to receive more than was sent', function (): void {
    $transfer = $this->transfers->create($this->inventory, [
        'type' => TransferType::WarehouseToWarehouse,
        'from_warehouse_id' => $this->warehouse->getKey(),
        'to_warehouse_id' => $this->otherWarehouse->getKey(),
    ]);
    $line = TransferLine::query()->create([
        'transfer_id' => $transfer->getKey(),
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'from_location_id' => $this->bin->getKey(),
        'qty_sent' => 10,
    ]);
    $this->transfers->ship($this->inventory, $transfer->refresh());

    expect(fn () => $this->transfers->receive($this->inventory, $transfer->refresh(), [
        $line->getKey() => ['qty' => 11, 'to_location_id' => $this->remoteBin->getKey()],
    ]))->toThrow(InventoryControlException::class);
});

it('breaks a pallet of cartons into loose pieces without changing base quantity or cost', function (): void {
    $units = icUnits($this->product, 12);
    $pallet = Pallet::factory()->create(['warehouse_id' => $this->warehouse->getKey(), 'location_id' => $this->bin->getKey()]);
    icReceive($this->product, $this->bin, 24, 500, ['pallet' => $pallet]);
    $lot = Lot::query()->where('product_id', $this->product->getKey())->latest('id')->firstOrFail();
    $totalBefore = icOnHand($this->bin, $this->product);

    $conversion = $this->conversions->breakUnit($this->inventory, $lot, $this->bin, $units['carton'], 2, $units['piece'], $pallet);

    expect($conversion->type)->toBe(UnitConversionType::Break)
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta($totalBefore, 0.0001)
        ->and((float) StockBalance::query()->where('pallet_id', $pallet->getKey())->sum('qty_on_hand'))->toEqualWithDelta(0.0, 0.0001)
        ->and(StockMovement::query()->where('type', MovementType::UnitBreak->value)->where('unit_cost_cents', 500)->exists())->toBeTrue();
});

it('repacks loose pieces into a new carton pallet at the same cost', function (): void {
    $units = icUnits($this->product, 12);

    $conversion = $this->conversions->repack($this->inventory, $this->lot, $this->bin, $units['carton'], 1);

    expect($conversion->type)->toBe(UnitConversionType::Repack)
        ->and($conversion->to_uom_qty)->toEqualWithDelta(1.0, 0.0001)
        ->and(StockMovement::query()->where('type', MovementType::Repack->value)->exists())->toBeTrue()
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta(100.0, 0.0001)
        ->and(UnitConversion::query()->count())->toBe(1);
});

it('refuses a break whose target is not smaller than the source', function (): void {
    $units = icUnits($this->product, 12);

    expect(fn () => $this->conversions->breakUnit($this->inventory, $this->lot, $this->bin, $units['piece'], 2, $units['carton']))
        ->toThrow(InventoryControlException::class);
});
