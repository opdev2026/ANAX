<?php

use App\Enums\StockCountState;
use App\Enums\StockCountType;
use App\Filament\Resources\StockCounts\Pages\CreateStockCount;
use App\Models\StockCount;
use App\Models\Warehouse;
use App\Services\InventoryControl\StockCountService;
use Livewire\Livewire;

require_once __DIR__.'/InventoryControlFixtures.php';

beforeEach(function (): void {
    icReferenceData();

    $this->warehouse = Warehouse::factory()->create();
    $this->bin = icBin($this->warehouse);
    $this->product = icProduct();
    icReceive($this->product, $this->bin, 123, 500);
    $this->manager = icUser('manager');
    $this->counter = icUser('inventory');
});

it('schedules a count from the create page with only the required fields', function (): void {
    $this->actingAs($this->manager);

    Livewire::test(CreateStockCount::class)
        ->fillForm([
            'warehouse_id' => $this->warehouse->getKey(),
            'type' => StockCountType::Cycle->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $count = StockCount::query()->sole();

    expect($count->state)->toBe(StockCountState::Scheduled)
        ->and($count->warehouse_id)->toBe($this->warehouse->getKey());
});

it('renders the count list and the count page for a manager', function (): void {
    $this->actingAs($this->manager);
    $count = app(StockCountService::class)->schedule($this->manager, [
        'warehouse_id' => $this->warehouse->getKey(),
        'type' => StockCountType::Full,
    ]);

    $this->get(route('filament.admin.resources.stock-counts.index'))->assertOk()->assertSee($count->number);
    $this->get(route('filament.admin.resources.stock-counts.view', $count))->assertOk();
});

it('never shows expected quantities to a counter, on the page or in the count lines', function (): void {
    $this->actingAs($this->manager);
    $service = app(StockCountService::class);
    $count = $service->start($this->manager, $service->schedule($this->manager, [
        'warehouse_id' => $this->warehouse->getKey(),
        'type' => StockCountType::Full,
    ]));

    $this->actingAs($this->counter);

    $this->get(route('filament.admin.resources.stock-counts.view', $count))
        ->assertOk()
        ->assertDontSee('123.0000')
        ->assertDontSee('Expected')
        ->assertDontSee('Variance value');
});

it('hides the variance value column from a user without view_cost', function (): void {
    $this->actingAs($this->counter);

    $this->get(route('filament.admin.resources.stock-counts.index'))
        ->assertOk()
        ->assertDontSee('total_variance_value_cents&quot;,&quot;label&quot;:&quot;Variance value&quot;,&quot;isHidden&quot;:false', false);
});

it('shows the variance value column to a user with view_cost', function (): void {
    $this->actingAs(ownerUser());

    $this->get(route('filament.admin.resources.stock-counts.index'))
        ->assertOk()
        ->assertSee('total_variance_value_cents&quot;,&quot;label&quot;:&quot;Variance value&quot;,&quot;isHidden&quot;:false', false);
});
