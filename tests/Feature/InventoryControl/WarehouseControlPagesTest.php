<?php

use App\Enums\AdjustmentState;
use App\Enums\StockCountType;
use App\Enums\TransferState;
use App\Enums\TransferType;
use App\Filament\Warehouse\Pages\CountSheet;
use App\Filament\Warehouse\Pages\KitDesk;
use App\Filament\Warehouse\Pages\QuickAdjustment;
use App\Filament\Warehouse\Pages\ReplenishmentQueue;
use App\Filament\Warehouse\Pages\TransferDesk;
use App\Filament\Warehouse\Pages\UnitBreakDesk;
use App\Models\Lot;
use App\Models\StockAdjustment;
use App\Models\StockCountLine;
use App\Models\Transfer;
use App\Models\Warehouse;
use App\Services\InventoryControl\StockCountService;
use App\Services\InventoryControl\TransferService;
use Livewire\Livewire;

require_once __DIR__.'/InventoryControlFixtures.php';

beforeEach(function (): void {
    icReferenceData();

    $this->warehouse = Warehouse::factory()->create();
    $this->bin = icBin($this->warehouse);
    $this->product = icProduct();
    icReceive($this->product, $this->bin, 50, 400);
    icReceive($this->product, $this->bin, 41.25, 400);
    $this->lot = Lot::query()->where('product_id', $this->product->getKey())->orderBy('id')->firstOrFail();
    $this->manager = icUser('manager');
});

it('lets only users holding the matching permission open each warehouse desk', function (string $page, string $role, bool $allowed): void {
    $this->actingAs(icUser($role));

    expect($page::canAccess())->toBe($allowed);
})->with([
    'count sheet for inventory' => [CountSheet::class, 'inventory', true],
    'count sheet for seller' => [CountSheet::class, 'seller', false],
    'quick adjustment for inventory' => [QuickAdjustment::class, 'inventory', true],
    'quick adjustment for seller' => [QuickAdjustment::class, 'seller', false],
    'transfer desk for inventory' => [TransferDesk::class, 'inventory', true],
    'transfer desk for seller' => [TransferDesk::class, 'seller', false],
    'unit break desk for inventory' => [UnitBreakDesk::class, 'inventory', true],
    'unit break desk for seller' => [UnitBreakDesk::class, 'seller', false],
    'kit desk for inventory' => [KitDesk::class, 'inventory', true],
    'kit desk for seller' => [KitDesk::class, 'seller', false],
    'replenishment queue for inventory' => [ReplenishmentQueue::class, 'inventory', true],
    'replenishment queue for seller' => [ReplenishmentQueue::class, 'seller', false],
]);

it('shows a counter the bin to count without the expected quantity, and saves the count', function (): void {
    $counter = icUser('inventory');
    $counter->forceFill(['home_warehouse_id' => $this->warehouse->getKey()])->save();

    $counts = app(StockCountService::class);
    $count = $counts->schedule($this->manager, [
        'warehouse_id' => $this->warehouse->getKey(),
        'type' => StockCountType::Full,
        'scheduled_for' => now()->toDateString(),
        'is_blind' => true,
        'freeze_movements' => false,
    ]);
    $counts->start($this->manager, $count);

    $page = Livewire::actingAs($counter)
        ->test(CountSheet::class)
        ->set('countId', $count->getKey())
        ->set('binCode', $this->bin->code)
        ->call('scanBin');

    expect($page->html())
        ->not->toContain('91.25')
        ->not->toContain('91.2500')
        ->not->toContain('Expected');

    $line = StockCountLine::query()->where('stock_count_id', $count->getKey())->where('lot_id', $this->lot->getKey())->sole();

    $page->set("quantities.{$line->getKey()}", '50')
        ->call('saveLine', $line->getKey())
        ->assertHasNoErrors();

    expect($line->refresh()->counted_qty)->toEqualWithDelta(50.0, 0.0001);
});

it('sends a quick adjustment for approval and leaves the stock where it is', function (): void {
    $inventory = icUser('inventory');
    $inventory->forceFill(['home_warehouse_id' => $this->warehouse->getKey()])->save();

    Livewire::actingAs($inventory)
        ->test(QuickAdjustment::class)
        ->set('binCode', $this->bin->code)
        ->set('sku', $this->product->sku)
        ->set('lotNumber', $this->lot->lot_number)
        ->set('change', '-4')
        ->set('reasonCodeId', (string) icReason('DAMAGE')->getKey())
        ->call('submit')
        ->assertHasNoErrors();

    $adjustment = StockAdjustment::query()->sole();

    expect($adjustment->state)->toBe(AdjustmentState::PendingApproval)
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta(91.25, 0.0001);
});

it('ships a bin to bin transfer from the transfer desk', function (): void {
    $destination = icBin($this->warehouse);
    $transfer = app(TransferService::class)->createWithLines($this->manager, [
        'type' => TransferType::BinToBin,
        'from_warehouse_id' => $this->warehouse->getKey(),
    ], [[
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'from_location_id' => $this->bin->getKey(),
        'to_location_id' => $destination->getKey(),
        'qty_sent' => 10,
    ]]);

    Livewire::actingAs(icUser('inventory'))
        ->test(TransferDesk::class)
        ->call('ship', $transfer->getKey());

    expect(Transfer::query()->findOrFail($transfer->getKey())->state)->toBe(TransferState::Completed)
        ->and(icOnHand($destination, $this->product))->toEqualWithDelta(10.0, 0.0001);
});
