<?php

use App\Enums\AllocationBasis;
use App\Enums\LandedCostAllocationType;
use App\Enums\LocationType;
use App\Enums\LotStage;
use App\Enums\MovementType;
use App\Enums\PutawayTaskStatus;
use App\Enums\StockStatus;
use App\Events\PutawayCompleted;
use App\Models\LandedCostAllocation;
use App\Models\Lot;
use App\Models\PurchaseOrderCharge;
use App\Models\PutawayTask;
use App\Models\Receipt;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Costing\LandedCostService;
use App\Services\Inventory\InventoryService;
use App\Services\Receiving\ReceivingException;
use App\Services\Receiving\ReceivingService;
use App\Services\Warehouse\PutawayService;
use App\Services\Warehouse\PutawaySuggester;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/ReceivingFixtures.php';

beforeEach(function (): void {
    $this->setup = receivingSetup();
    $this->receiver = receivingUser('inventory');
    $this->warehouse = $this->setup['warehouse'];
    $this->product = $this->setup['product'];
    $this->receiving = systemLocationOf($this->warehouse, LocationType::Receiving);
});

/**
 * Confirms a receipt of $cartons for the setup order with one lot of the whole quantity. Returns the receipt.
 */
function confirmedReceipt(array $setup, User $user, float $cartons, string $lot = 'LOT-PA'): Receipt
{
    $service = app(ReceivingService::class);
    $receipt = $service->startReceipt($user, $setup['po']);
    $line = $service->scanItem($user, $receipt, $setup['barcode'], $cartons);
    $service->addLot($user, $line, $cartons * 24, $lot, now()->addYear());
    $service->confirm($user, $receipt);

    return $receipt->refresh();
}

it('suggests the product default bin when it has room', function (): void {
    $default = receivingBin($this->warehouse, ['code' => 'DEF-1']);
    $this->product->forceFill(['default_location_id' => $default->getKey()])->save();

    $suggested = app(PutawaySuggester::class)->suggest($this->product->refresh(), $this->warehouse, 24);

    expect($suggested?->getKey())->toBe($default->getKey());
});

it('suggests the nearest free bin when the default bin is full', function (): void {
    $full = receivingBin($this->warehouse, ['code' => 'FULL-1', 'capacity_pallets' => 1]);
    app(InventoryService::class)->receive($this->receiver, $this->product, $full, 24, 50, ['lot_number' => 'OTHER', 'expires_on' => now()->addYear(), 'stage' => LotStage::Available]);
    $this->product->forceFill(['default_location_id' => $full->getKey()])->save();

    $near = receivingBin($this->warehouse, ['code' => 'NEAR-1', 'pick_sequence' => 1]);
    receivingBin($this->warehouse, ['code' => 'FAR-1', 'pick_sequence' => 900]);

    $suggested = app(PutawaySuggester::class)->suggest($this->product->refresh(), $this->warehouse, 24);

    expect($suggested?->getKey())->toBe($near->getKey());
});

it('refuses a bin that is full', function (): void {
    $full = receivingBin($this->warehouse, ['code' => 'FULL-2', 'capacity_pallets' => 1]);
    app(InventoryService::class)->receive($this->receiver, $this->product, $full, 24, 50, ['lot_number' => 'OTHER', 'expires_on' => now()->addYear(), 'stage' => LotStage::Available]);

    $problem = app(PutawaySuggester::class)->binProblem($full, $this->product, 24);

    expect($problem)->toBe('it is full');
});

it('refuses to put away into a receiving bin: the wrong bin type is not accepted', function (): void {
    $receipt = confirmedReceipt($this->setup, $this->receiver, 2);
    $task = PutawayTask::query()->where('source_id', $receipt->getKey())->where('status', PutawayTaskStatus::Pending->value)->sole();

    expect(fn () => app(PutawayService::class)->complete($this->receiver, $task, $this->receiving->code))
        ->toThrow(ReceivingException::class, 'put-away goes to a storage bin');
});

it('completes put-away: the stock moves to the scanned bin as available and PutawayCompleted fires', function (): void {
    Event::fake([PutawayCompleted::class]);
    $receipt = confirmedReceipt($this->setup, $this->receiver, 2);
    $task = PutawayTask::query()->where('source_id', $receipt->getKey())->sole();
    $bin = receivingBin($this->warehouse, ['code' => 'A-01-01']);

    $done = app(PutawayService::class)->complete($this->receiver, $task, $bin->barcode ?? $bin->code);

    expect($done->status)->toBe(PutawayTaskStatus::Done)
        ->and($done->confirmed_location_id)->toBe($bin->getKey())
        ->and(productOnHandAt($bin, $this->product, StockStatus::Available))->toBe(48.0)
        ->and(productOnHandAt($this->receiving, $this->product))->toBe(0.0)
        ->and(StockMovement::query()->where('type', MovementType::PutAway->value)->exists())->toBeTrue();

    Event::assertDispatched(PutawayCompleted::class, fn (PutawayCompleted $event): bool => $event->putawayTask->getKey() === $task->getKey());
});

it('spreads an estimated freight charge over the lines by value and raises the lot cost', function (): void {
    $receipt = confirmedReceipt($this->setup, $this->receiver, 10);

    PurchaseOrderCharge::factory()->create([
        'purchase_order_id' => $this->setup['po']->getKey(),
        'estimated_cents' => 1200,
        'allocation_basis' => AllocationBasis::Value,
    ]);

    app(LandedCostService::class)->allocateEstimates($receipt);

    $estimate = LandedCostAllocation::query()->where('receipt_id', $receipt->getKey())->where('type', LandedCostAllocationType::Estimate->value)->sole();
    $lot = Lot::query()->where('lot_number', 'LOT-PA')->sole();

    expect($estimate->amount_cents)->toBe(1200)
        ->and($receipt->refresh()->estimated_charges_cents)->toBe(1200)
        ->and($lot->unit_cost_cents)->toBe(55); // 50 ordered + 1200 over 240 pieces
});

it('replaces an estimate with the actual bill: lot cost moves, the issued share goes to COGS and the rest to the average', function (): void {
    $receipt = confirmedReceipt($this->setup, $this->receiver, 10);
    $charge = PurchaseOrderCharge::factory()->create([
        'purchase_order_id' => $this->setup['po']->getKey(),
        'estimated_cents' => 1200,
        'allocation_basis' => AllocationBasis::Value,
    ]);
    $landed = app(LandedCostService::class);
    $landed->allocateEstimates($receipt);

    $lot = Lot::query()->where('lot_number', 'LOT-PA')->sole();
    $pallet = StockBalance::query()->where('lot_id', $lot->getKey())->sole()->pallet;
    app(InventoryService::class)->issue($this->receiver, $lot, $this->receiving, 120, ['pallet' => $pallet]);
    $averageBefore = (int) $this->product->refresh()->average_cost_cents;

    $result = $landed->applyActualLandedCost($receipt, $charge, 2400, vendorBillLineId: 77);

    $lot->refresh();
    expect($result['delta_cents'])->toBe(1200)
        ->and($result['cogs_adjustment_cents'])->toBe(600)
        ->and($result['inventory_adjustment_cents'])->toBe(600)
        ->and($lot->unit_cost_cents)->toBe(60)
        ->and((int) $this->product->refresh()->average_cost_cents)->toBe($averageBefore + 5)
        ->and(LandedCostAllocation::query()->where('type', LandedCostAllocationType::Actual->value)->where('vendor_bill_line_id', 77)->exists())->toBeTrue()
        ->and(LandedCostAllocation::query()->where('type', LandedCostAllocationType::Estimate->value)->where('is_superseded', true)->exists())->toBeTrue();
});
