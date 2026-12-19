<?php

use App\Enums\AdjustmentState;
use App\Filament\Resources\StockAdjustments\Pages\CreateStockAdjustment;
use App\Filament\Resources\StockAdjustments\Pages\ListStockAdjustments;
use App\Models\Lot;
use App\Models\StockAdjustment;
use App\Models\Warehouse;
use App\Services\InventoryControl\AdjustmentService;
use Livewire\Livewire;

require_once __DIR__.'/InventoryControlFixtures.php';

beforeEach(function (): void {
    icReferenceData();

    $this->warehouse = Warehouse::factory()->create();
    $this->bin = icBin($this->warehouse);
    $this->product = icProduct();
    icReceive($this->product, $this->bin, 50, 400);
    $this->lot = Lot::query()->where('product_id', $this->product->getKey())->firstOrFail();
    $this->requester = icUser('inventory');
    $this->manager = icUser('manager');
});

it('saves a draft adjustment from the create page with only the warehouse', function (): void {
    $this->actingAs($this->requester);

    Livewire::test(CreateStockAdjustment::class)
        ->fillForm(['warehouse_id' => $this->warehouse->getKey()])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(StockAdjustment::query()->sole()->state)->toBe(AdjustmentState::Draft);
});

it('saves the lines of a draft with the adjustment and prices them', function (): void {
    $this->actingAs($this->requester);

    Livewire::test(CreateStockAdjustment::class)
        ->fillForm([
            'warehouse_id' => $this->warehouse->getKey(),
            'reason_code_id' => icReason('DAMAGE')->getKey(),
            'lines' => [[
                'product_id' => $this->product->getKey(),
                'lot_id' => $this->lot->getKey(),
                'location_id' => $this->bin->getKey(),
                'qty_delta' => -4,
            ]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $adjustment = StockAdjustment::query()->with('lines')->sole();

    expect($adjustment->lines)->toHaveCount(1)
        ->and($adjustment->total_value_cents)->toBe(1600)
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta(50.0, 0.0001);
});

it('shows Approve only to an approver who did not raise the adjustment', function (): void {
    $this->actingAs($this->requester);
    $adjustment = app(AdjustmentService::class)->quickAdjustment(
        $this->manager, $this->warehouse, $this->lot, $this->bin, -4.0, icReason('DAMAGE'),
    );

    $this->actingAs(icUser('manager'));
    Livewire::test(ListStockAdjustments::class)->assertTableActionVisible('approveAdjustment', $adjustment);

    $this->actingAs($this->manager);
    Livewire::test(ListStockAdjustments::class)->assertTableActionHidden('approveAdjustment', $adjustment);
});

it('approves a pending adjustment from the list and posts the stock movement', function (): void {
    $adjustment = app(AdjustmentService::class)->quickAdjustment(
        $this->requester, $this->warehouse, $this->lot, $this->bin, -4.0, icReason('DAMAGE'),
    );

    $this->actingAs($this->manager);
    Livewire::test(ListStockAdjustments::class)->callTableAction('approveAdjustment', $adjustment);

    expect($adjustment->refresh()->state)->toBe(AdjustmentState::Posted)
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta(46.0, 0.0001);
});
