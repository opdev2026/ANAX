<?php

use App\Enums\DisposalState;
use App\Enums\TransferState;
use App\Enums\TransferType;
use App\Filament\Resources\Disposals\Pages\CreateDisposal;
use App\Filament\Resources\Disposals\Pages\ListDisposals;
use App\Filament\Resources\Transfers\Pages\CreateTransfer;
use App\Models\Disposal;
use App\Models\Lot;
use App\Models\Transfer;
use App\Models\Warehouse;
use Livewire\Livewire;

require_once __DIR__.'/InventoryControlFixtures.php';

beforeEach(function (): void {
    icReferenceData();

    $this->warehouse = Warehouse::factory()->create();
    $this->bin = icBin($this->warehouse);
    $this->destinationBin = icBin($this->warehouse);
    $this->product = icProduct();
    icReceive($this->product, $this->bin, 50, 400);
    $this->lot = Lot::query()->where('product_id', $this->product->getKey())->firstOrFail();
});

it('saves a bin to bin transfer draft from the create page with only the source warehouse', function (): void {
    $this->actingAs(icUser('inventory'));

    Livewire::test(CreateTransfer::class)
        ->fillForm(['from_warehouse_id' => $this->warehouse->getKey()])
        ->call('create')
        ->assertHasNoFormErrors();

    $transfer = Transfer::query()->sole();

    expect($transfer->type)->toBe(TransferType::BinToBin)
        ->and($transfer->state)->toBe(TransferState::Draft)
        ->and($transfer->lines()->count())->toBe(0);
});

it('saves a transfer draft with its lines and leaves the stock where it is until shipped', function (): void {
    $this->actingAs(icUser('inventory'));

    Livewire::test(CreateTransfer::class)
        ->fillForm([
            'from_warehouse_id' => $this->warehouse->getKey(),
            'lines' => [[
                'product_id' => $this->product->getKey(),
                'lot_id' => $this->lot->getKey(),
                'from_location_id' => $this->bin->getKey(),
                'to_location_id' => $this->destinationBin->getKey(),
                'qty_sent' => 10,
            ]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $transfer = Transfer::query()->with('lines')->sole();

    expect($transfer->lines)->toHaveCount(1)
        ->and($transfer->state)->toBe(TransferState::Draft)
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta(50.0, 0.0001)
        ->and(icOnHand($this->destinationBin, $this->product))->toEqualWithDelta(0.0, 0.0001);
});

it('saves a disposal draft from the create page with only the warehouse and type', function (): void {
    $this->actingAs(icUser('inventory'));

    Livewire::test(CreateDisposal::class)
        ->fillForm(['warehouse_id' => $this->warehouse->getKey()])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Disposal::query()->sole()->state)->toBe(DisposalState::Draft);
});

it('shows the disposal value only to a user who can view cost', function (): void {
    $this->actingAs(icUser('inventory'));
    Livewire::test(ListDisposals::class)->assertTableColumnHidden('total_value_cents');

    $this->actingAs(ownerUser());
    Livewire::test(ListDisposals::class)->assertTableColumnVisible('total_value_cents');
});
