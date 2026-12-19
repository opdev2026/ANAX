<?php

use App\Enums\StockCountType;
use App\Models\Lot;
use App\Models\Warehouse;
use App\Services\InventoryControl\StockCountService;

require_once __DIR__.'/InventoryControlFixtures.php';

beforeEach(function (): void {
    icReferenceData();

    $this->warehouse = Warehouse::factory()->create();
    $this->bin = icBin($this->warehouse, ['code' => 'PRINT-BIN-1']);
    $this->product = icProduct();
    icReceive($this->product, $this->bin, 91.25, 400);
    $this->lot = Lot::query()->where('product_id', $this->product->getKey())->firstOrFail();

    $manager = icUser('manager');
    $counts = app(StockCountService::class);
    $this->count = $counts->schedule($manager, [
        'warehouse_id' => $this->warehouse->getKey(),
        'type' => StockCountType::Full,
        'scheduled_for' => now()->toDateString(),
        'is_blind' => true,
        'freeze_movements' => false,
    ]);
    $counts->start($manager, $this->count);
});

it('prints the blind count sheet with the bin and product but without the expected quantity', function (): void {
    $this->actingAs(icUser('inventory'));

    $this->get(route('filament.admin.stock-counts.sheet', $this->count))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertSee('PRINT-BIN-1')
        ->assertSee($this->product->sku)
        ->assertSee($this->lot->lot_number)
        ->assertDontSee('91.25')
        ->assertDontSee('91.2500');
});

it('refuses the count sheet to a user who cannot record counts', function (): void {
    $this->actingAs(icUser('seller'));

    $this->get(route('filament.admin.stock-counts.sheet', $this->count))->assertForbidden();
});
