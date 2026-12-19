<?php

use App\Enums\MovementType;
use App\Enums\StockStatus;
use App\Exceptions\ImmutableRecordException;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Inventory\InventoryException;
use App\Services\Inventory\InventoryService;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->owner = ownerUser();
    $this->product = Product::factory()->active()->create();
    $this->bin = stockLocation(null, ['type' => 'storage']);
});

it('refuses to update a stock movement', function () {
    $movement = receiveStock($this->product, $this->bin, 5);

    expect(fn () => $movement->update(['qty' => 99]))
        ->toThrow(ImmutableRecordException::class, 'immutable');

    expect((float) StockMovement::query()->findOrFail($movement->getKey())->qty)->toBe(5.0);
});

it('refuses to delete, force delete or restore a stock movement', function () {
    $movement = receiveStock($this->product, $this->bin, 5);

    expect(fn () => $movement->delete())->toThrow(ImmutableRecordException::class)
        ->and(fn () => $movement->forceDelete())->toThrow(ImmutableRecordException::class)
        ->and(fn () => $movement->restore())->toThrow(ImmutableRecordException::class);

    expect(StockMovement::query()->whereKey($movement->getKey())->exists())->toBeTrue();
});

it('links a reversal to the original movement in both directions', function () {
    $movement = receiveStock($this->product, $this->bin, 10);

    $reversal = app(InventoryService::class)->reverse($this->owner, $movement, 'Keyed twice');

    expect($reversal->type)->toBe(MovementType::Reversal)
        ->and($reversal->reverses_movement_id)->toBe($movement->getKey())
        ->and($movement->refresh()->reversedBy->getKey())->toBe($reversal->getKey())
        ->and((float) $reversal->qty)->toBe(10.0)
        ->and($reversal->from_location_id)->toBe($this->bin->getKey())
        ->and($reversal->to_location_id)->toBeNull()
        ->and($reversal->notes)->toBe('Keyed twice');

    expect((float) onHandAt($this->bin, $movement->lot()->first()))->toBe(0.0);
});

it('reverses a transfer by swapping its locations and keeping the statuses', function () {
    $other = stockLocation();
    $movement = receiveStock($this->product, $this->bin, 10);
    $transfer = app(InventoryService::class)->transfer($this->owner, $movement->lot()->first(), $this->bin, $other, 4);

    $reversal = app(InventoryService::class)->reverse($this->owner, $transfer, 'Wrong bin');

    expect($reversal->from_location_id)->toBe($other->getKey())
        ->and($reversal->to_location_id)->toBe($this->bin->getKey())
        ->and($reversal->from_status)->toBe(StockStatus::Available)
        ->and((float) onHandAt($this->bin, $movement->lot()->first()))->toBe(10.0);
});

it('reverses at most once and never reverses a reversal', function () {
    $movement = receiveStock($this->product, $this->bin, 10);
    $reversal = app(InventoryService::class)->reverse($this->owner, $movement, 'Wrong item');

    expect(fn () => app(InventoryService::class)->reverse($this->owner, $movement, 'Again'))
        ->toThrow(InventoryException::class, 'already been reversed');

    expect(fn () => app(InventoryService::class)->reverse($this->owner, $reversal, 'Undo the undo'))
        ->toThrow(InventoryException::class, 'already been reversed');
});

it('requires a reason and the reverse permission', function () {
    $movement = receiveStock($this->product, $this->bin, 10);

    expect(fn () => app(InventoryService::class)->reverse($this->owner, $movement, ' '))
        ->toThrow(InventoryException::class, 'reason is required');

    expect(fn () => app(InventoryService::class)->reverse(userWithRole('inventory'), $movement, 'Wrong'))
        ->toThrow(AuthorizationException::class);

    expect(app(InventoryService::class)->reverse(userWithRole('manager'), $movement, 'Wrong'))->toBeInstanceOf(StockMovement::class);
});

it('keeps a receipt reversal possible only while the stock is still on hand', function () {
    $movement = receiveStock($this->product, $this->bin, 10);
    app(InventoryService::class)->issue($this->owner, $movement->lot()->first(), $this->bin, 8);

    expect(fn () => app(InventoryService::class)->reverse($this->owner, $movement, 'Receipt error'))
        ->toThrow(InsufficientStockException::class);
});
