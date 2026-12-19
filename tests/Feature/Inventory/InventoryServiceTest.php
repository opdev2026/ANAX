<?php

use App\Data\MovementData;
use App\Enums\CostingMethod;
use App\Enums\LocationType;
use App\Enums\LotStage;
use App\Enums\MovementType;
use App\Enums\ProductStatus;
use App\Enums\StockStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\ProductStockSummary;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\Zone;
use App\Services\Inventory\CostingService;
use App\Services\Inventory\InventoryException;
use App\Services\Inventory\InventoryService;
use App\Settings\InventorySettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->owner = ownerUser();
    $this->inventory = app(InventoryService::class);
    $this->product = Product::factory()->active()->create();
    $this->warehouse = Warehouse::factory()->create();
    $this->bin = stockLocation($this->warehouse, ['type' => LocationType::Storage]);
});

it('creates an internal lot, a balance and a receipt movement when stock is received', function () {
    $movement = receiveStock($this->product, $this->bin, 24, 350);

    $lot = lotOf($movement);

    expect($lot->is_internal)->toBeTrue()
        ->and($lot->lot_number)->toStartWith('LOT-')
        ->and($movement->type)->toBe(MovementType::Receipt)
        ->and((float) $movement->qty)->toBe(24.0)
        ->and($movement->to_status)->toBe(StockStatus::Available)
        ->and((float) onHandAt($this->bin, $lot))->toBe(24.0)
        ->and($movement->total_cost_cents)->toBe(24 * 350);
});

it('requires a vendor lot number for lot-tracked products and an expiry for expiry-tracked ones', function () {
    $tracked = Product::factory()->active()->lotTracked()->create();

    expect(fn () => receiveStock($tracked, $this->bin, 5))
        ->toThrow(InventoryException::class, 'vendor lot number');

    expect(fn () => receiveStock($tracked, $this->bin, 5, 500, ['lot_number' => 'V-1']))
        ->toThrow(InventoryException::class, 'expiry date');

    $movement = receiveStock($tracked, $this->bin, 5, 500, ['lot_number' => 'V-1', 'expires_on' => now()->addMonths(6)->toDateString()]);

    expect(lotOf($movement)->lot_number)->toBe('V-1')
        ->and(lotOf($movement)->is_internal)->toBeFalse();
});

it('reuses the lot when the same vendor lot is received again', function () {
    $first = receiveStock($this->product, $this->bin, 5, 500, ['lot_number' => 'SAME']);
    $second = receiveStock($this->product, $this->bin, 7, 500, ['lot_number' => 'SAME']);

    expect($second->lot_id)->toBe($first->lot_id)
        ->and((float) onHandAt($this->bin, lotOf($first)))->toBe(12.0);
});

it('recalculates the weighted average cost on receipt', function () {
    receiveStock($this->product, $this->bin, 10, 500);
    receiveStock($this->product, $this->bin, 10, 700);

    expect($this->product->refresh()->average_cost_cents)->toBe(600);
});

it('locks the costing method on the first receipt', function () {
    $settings = app(InventorySettings::class);

    expect($settings->costing_locked)->toBeFalse();

    receiveStock($this->product, $this->bin, 1);

    expect(app(InventorySettings::class)->costing_locked)->toBeTrue();
});

it('refuses to change the costing method once stock has been received', function () {
    receiveStock($this->product, $this->bin, 1);

    expect(fn () => app(CostingService::class)->changeMethod(CostingMethod::Fifo))
        ->toThrow(InventoryException::class, 'costing method is locked');
});

it('costs issues at the average under weighted average and at the lot cost under FIFO', function () {
    $cheap = receiveStock($this->product, $this->bin, 10, 400);
    receiveStock($this->product, $this->bin, 10, 800);

    $issue = $this->inventory->issue($this->owner, lotOf($cheap), $this->bin, 5);

    expect($issue->unit_cost_cents)->toBe(600);

    $settings = app(InventorySettings::class);
    $settings->costing_method = CostingMethod::Fifo->value;
    $settings->save();

    $fifoIssue = $this->inventory->issue($this->owner, lotOf($cheap), $this->bin, 5);

    expect($fifoIssue->unit_cost_cents)->toBe(400);
});

it('never takes a balance below zero', function () {
    $movement = receiveStock($this->product, $this->bin, 10);

    expect(fn () => $this->inventory->issue($this->owner, lotOf($movement), $this->bin, 11))
        ->toThrow(InsufficientStockException::class, 'Only 10 units are available');

    expect((float) onHandAt($this->bin, lotOf($movement)))->toBe(10.0);
    expect(StockMovement::query()->count())->toBe(1);
});

it('refuses a second issue that would exceed the balance, as in two competing picks', function () {
    $movement = receiveStock($this->product, $this->bin, 10);
    $lot = lotOf($movement);

    $this->inventory->issue($this->owner, $lot, $this->bin, 6);

    expect(fn () => $this->inventory->issue($this->owner, $lot, $this->bin, 6))
        ->toThrow(InsufficientStockException::class);

    expect((float) onHandAt($this->bin, $lot))->toBe(4.0);
});

it('re-reads the balance row inside the transaction before changing it', function () {
    $movement = receiveStock($this->product, $this->bin, 10);
    $lot = lotOf($movement);
    $reads = [];

    DB::listen(function ($query) use (&$reads): void {
        if (str_contains($query->sql, 'from "stock_balances"') && str_starts_with(strtolower($query->sql), 'select')) {
            $reads[] = DB::transactionLevel();
        }
    });

    $this->inventory->issue($this->owner, $lot, $this->bin, 3);

    expect($reads)->not->toBeEmpty()
        ->and(min($reads))->toBeGreaterThanOrEqual(1);
});

it('keeps reserved quantity out of what an issue may take', function () {
    $movement = receiveStock($this->product, $this->bin, 10);
    $lot = lotOf($movement);
    StockBalance::query()->where('lot_id', $lot->getKey())->update(['qty_reserved' => 8]);

    expect(fn () => $this->inventory->issue($this->owner, $lot, $this->bin, 5))
        ->toThrow(InsufficientStockException::class);

    $this->inventory->issue($this->owner, $lot, $this->bin, 2);

    expect((float) onHandAt($this->bin, $lot))->toBe(8.0);
});

it('refuses to move stock into a frozen location', function () {
    $frozen = stockLocation($this->warehouse, ['is_frozen' => true]);
    $movement = receiveStock($this->product, $this->bin, 10);

    expect(fn () => $this->inventory->transfer($this->owner, lotOf($movement), $this->bin, $frozen, 5))
        ->toThrow(InventoryException::class, 'is frozen');
});

it('refuses to move stock into a location whose zone is frozen', function () {
    $zone = Zone::factory()->frozen()->create(['warehouse_id' => $this->warehouse->getKey()]);
    $inZone = stockLocation($this->warehouse, ['zone_id' => $zone->getKey()]);
    $movement = receiveStock($this->product, $this->bin, 10);

    expect(fn () => $this->inventory->transfer($this->owner, lotOf($movement), $this->bin, $inZone, 5))
        ->toThrow(InventoryException::class, 'is frozen');
});

it('refuses a status the destination does not accept', function () {
    $quarantine = stockLocation($this->warehouse, ['type' => LocationType::Quarantine, 'allowed_status' => StockStatus::Quarantine]);
    $movement = receiveStock($this->product, $this->bin, 10);

    expect(fn () => $this->inventory->transfer($this->owner, lotOf($movement), $this->bin, $quarantine, 5))
        ->toThrow(InventoryException::class, 'does not accept');

    $this->inventory->transfer($this->owner, lotOf($movement), $this->bin, $quarantine, 5, [
        'status' => StockStatus::Available,
        'to_status' => StockStatus::Quarantine,
    ]);

    expect((float) onHandAt($quarantine, lotOf($movement), StockStatus::Quarantine))->toBe(5.0);
});

it('refuses to make an expired lot available', function () {
    $movement = receiveStock($this->product, $this->bin, 5, 500, ['lot_number' => 'OLD', 'expires_on' => now()->addDays(30)->toDateString()]);
    $lot = lotOf($movement);
    $lot->forceFill(['expires_on' => now()->subDay()->toDateString()])->save();

    expect(fn () => $this->inventory->transfer($this->owner, $lot, $this->bin, stockLocation($this->warehouse), 1))
        ->toThrow(InventoryException::class, 'not sellable');

    expect(fn () => receiveStock($this->product, $this->bin, 1, 500, ['lot_number' => 'OLD-2', 'expires_on' => now()->subDay()->toDateString()]))
        ->toThrow(InventoryException::class, 'not sellable');
});

it('refuses to receive into a discontinued product', function () {
    $discontinued = Product::factory()->create(['status' => ProductStatus::Discontinued]);

    expect(fn () => receiveStock($discontinued, $this->bin, 1))
        ->toThrow(InventoryException::class, 'discontinued');
});

it('refuses a move that would change nothing', function () {
    $movement = receiveStock($this->product, $this->bin, 10);

    expect(fn () => $this->inventory->transfer($this->owner, lotOf($movement), $this->bin, $this->bin, 5))
        ->toThrow(InventoryException::class, 'would not change');
});

it('refuses a movement with a non-positive quantity', function () {
    $movement = receiveStock($this->product, $this->bin, 10);

    expect(fn () => $this->inventory->issue($this->owner, lotOf($movement), $this->bin, 0))
        ->toThrow(InventoryException::class, 'positive quantity');
});

it('moves stock between locations and keeps the status', function () {
    $other = stockLocation($this->warehouse);
    $movement = receiveStock($this->product, $this->bin, 10);

    $transfer = $this->inventory->transfer($this->owner, lotOf($movement), $this->bin, $other, 4);

    expect($transfer->type)->toBe(MovementType::Transfer)
        ->and($transfer->from_status)->toBe(StockStatus::Available)
        ->and($transfer->to_status)->toBe(StockStatus::Available)
        ->and((float) onHandAt($this->bin, lotOf($movement)))->toBe(6.0)
        ->and((float) onHandAt($other, lotOf($movement)))->toBe(4.0);
});

it('records a status change in place with the reason, where the location accepts the new status', function () {
    $movement = receiveStock($this->product, $this->bin, 10);
    $lot = lotOf($movement);

    $change = $this->inventory->changeStatus($this->owner, $lot, $this->bin, StockStatus::Available, StockStatus::OnHold, 3, 'Customer complaint');

    expect($change->type)->toBe(MovementType::StatusChange)
        ->and($change->to_status)->toBe(StockStatus::OnHold)
        ->and($change->notes)->toBe('Customer complaint')
        ->and((float) onHandAt($this->bin, $lot, StockStatus::OnHold))->toBe(3.0);

    expect(fn () => $this->inventory->changeStatus($this->owner, $lot, $this->bin, StockStatus::Available, StockStatus::OnHold, 1, ' '))
        ->toThrow(InventoryException::class, 'reason is required');

    expect(fn () => $this->inventory->changeStatus($this->owner, $lot, $this->bin, StockStatus::Available, StockStatus::Damaged, 1, 'Dropped'))
        ->toThrow(InventoryException::class, 'does not accept');
});

it('moves damaged stock into the damaged location with a status change', function () {
    $damaged = stockLocation($this->warehouse, ['type' => LocationType::Damaged, 'allowed_status' => StockStatus::Damaged]);
    $movement = receiveStock($this->product, $this->bin, 10);

    $this->inventory->transfer($this->owner, lotOf($movement), $this->bin, $damaged, 3, [
        'status' => StockStatus::Available,
        'to_status' => StockStatus::Damaged,
    ]);

    expect((float) onHandAt($damaged, lotOf($movement), StockStatus::Damaged))->toBe(3.0)
        ->and((float) onHandAt($this->bin, lotOf($movement)))->toBe(7.0);
});

it('puts a lot on hold, releases its reservations and restores it on release', function () {
    $movement = receiveStock($this->product, $this->bin, 10);
    $lot = lotOf($movement);

    $count = $this->inventory->placeLotOnHold($this->owner, $lot, 'Recall check');

    expect($count)->toBe(1)
        ->and(lotOf($movement)->is_on_hold)->toBeTrue()
        ->and((float) onHandAt($this->bin, $lot, StockStatus::OnHold))->toBe(10.0)
        ->and((float) onHandAt($this->bin, $lot))->toBe(0.0);

    expect(fn () => $this->inventory->transfer($this->owner, $lot, $this->bin, stockLocation($this->warehouse), 1, ['status' => StockStatus::OnHold, 'to_status' => StockStatus::Available]))
        ->toThrow(InventoryException::class);

    $released = $this->inventory->releaseLotHold($this->owner, lotOf($movement));

    expect($released)->toBe(1)
        ->and(lotOf($movement)->is_on_hold)->toBeFalse()
        ->and((float) onHandAt($this->bin, $lot))->toBe(10.0);
});

it('only lets roles with hold_lot place or release a hold', function () {
    $movement = receiveStock($this->product, $this->bin, 10);

    expect(fn () => $this->inventory->placeLotOnHold(userWithRole('inventory'), lotOf($movement), 'x'))
        ->toThrow(AuthorizationException::class);

    expect($this->inventory->placeLotOnHold(userWithRole('manager'), lotOf($movement), 'x'))->toBe(1);
});

it('corrects a lot expiry only with correct_lot_expiry and keeps the reason on the lot', function () {
    $movement = receiveStock($this->product, $this->bin, 10, 500, ['lot_number' => 'E-1', 'expires_on' => now()->addDays(10)->toDateString()]);
    $lot = lotOf($movement);

    expect(fn () => $this->inventory->correctLotExpiry(userWithRole('inventory'), $lot, now()->addYear(), 'typo'))
        ->toThrow(AuthorizationException::class);

    $corrected = $this->inventory->correctLotExpiry(userWithRole('manager'), $lot, now()->addYear(), 'Label misprint');

    expect($corrected->expires_on->toDateString())->toBe(now()->addYear()->toDateString())
        ->and($corrected->condition_notes)->toContain('Label misprint');
});

it('applies a move from a value object the way the service does', function () {
    $movement = receiveStock($this->product, $this->bin, 10);

    $issued = $this->inventory->move(new MovementData(
        type: MovementType::Pick,
        product: $this->product,
        lot: lotOf($movement),
        qty: 2,
        user: $this->owner,
        fromLocation: $this->bin,
        fromStatus: StockStatus::Available,
    ));

    expect($issued->type)->toBe(MovementType::Pick)
        ->and((float) onHandAt($this->bin, lotOf($movement)))->toBe(8.0);
});

it('keeps the lot stage sellable check for a lot that is short dated', function () {
    $movement = receiveStock($this->product, $this->bin, 4, 500, ['stage' => LotStage::ShortDated, 'expires_on' => now()->addDays(3)->toDateString()]);

    $this->inventory->transfer($this->owner, lotOf($movement), $this->bin, stockLocation($this->warehouse), 1);

    expect((float) onHandAt($this->bin, lotOf($movement)))->toBe(3.0);
});

it('updates the product stock summary after a move', function () {
    $movement = receiveStock($this->product, $this->bin, 10);

    $this->inventory->issue($this->owner, lotOf($movement), $this->bin, 4);

    $summary = ProductStockSummary::query()
        ->where('product_id', $this->product->getKey())
        ->where('warehouse_id', $this->warehouse->getKey())
        ->firstOrFail();

    expect((float) $summary->qty_on_hand)->toBe(6.0)
        ->and((float) $summary->qty_available)->toBe(6.0)
        ->and($summary->last_movement_at)->not->toBeNull();
});

it('undoes a receipt in the weighted average cost when the receipt is reversed', function () {
    receiveStock($this->product, $this->bin, 10, 100);
    $second = receiveStock($this->product, $this->bin, 10, 300);

    expect($this->product->refresh()->average_cost_cents)->toBe(200);

    $reversal = $this->inventory->reverse($this->owner, $second, 'Keyed against the wrong PO');

    expect($this->product->refresh()->average_cost_cents)->toBe(100)
        ->and($reversal->unit_cost_cents)->toBe(300)
        ->and($reversal->total_cost_cents)->toBe(3000);
});

it('keeps the average cost when the only receipt is reversed and nothing is left', function () {
    $receipt = receiveStock($this->product, $this->bin, 10, 250);

    $this->inventory->reverse($this->owner, $receipt, 'Duplicate receipt');

    expect($this->product->refresh()->average_cost_cents)->toBe(250);
});
