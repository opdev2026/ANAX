<?php

use App\Models\Lot;
use App\Models\Pallet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Inventory\StockExportService;
use App\Services\Inventory\WarehouseAccessService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

beforeEach(function () {
    $this->owner = ownerUser();
    $this->product = Product::factory()->active()->create();
    $this->warehouse = Warehouse::factory()->create();
    $this->bin = stockLocation($this->warehouse);
    $this->movement = receiveStock($this->product, $this->bin, 10, 750);
});

it('gives each role the warehouse permissions of the matrix', function (string $role, string $permission, bool $granted) {
    expect(userWithRole($role)->can($permission))->toBe($granted);
})->with([
    'manager may hold lots' => ['manager', 'hold_lot', true],
    'manager may reverse movements' => ['manager', 'reverse_stock_movement', true],
    'manager may correct expiry' => ['manager', 'correct_lot_expiry', true],
    'manager may generate locations' => ['manager', 'generate_locations', true],
    'inventory may view stock' => ['inventory', 'view_stock_on_hand', true],
    'inventory may move pallets' => ['inventory', 'move_pallet', true],
    'inventory may not hold lots' => ['inventory', 'hold_lot', false],
    'inventory may not reverse' => ['inventory', 'reverse_stock_movement', false],
    'inventory may not see costs' => ['inventory', 'view_cost', false],
    'inventory is limited to its home warehouse' => ['inventory', 'scope_all_warehouses', false],
    'seller sees every warehouse' => ['seller', 'scope_all_warehouses', true],
    'seller may not view stock on hand' => ['seller', 'view_stock_on_hand', false],
    'cashier has no warehouse permission' => ['cashier', 'view_any_warehouse', false],
    'accountant sees cost' => ['accountant', 'view_cost', true],
    'accountant views the ledger' => ['accountant', 'view_stock_movements', true],
    'cpa views but cannot reverse' => ['cpa', 'reverse_stock_movement', false],
    'driver has no stock access' => ['driver', 'view_stock_movements', false],
]);

it('keeps cost out of a stock balance and a lot for the inventory role', function () {
    $inventory = userWithRole('inventory');
    $this->actingAs($inventory);
    $balance = StockBalance::query()->where('lot_id', $this->movement->lot_id)->firstOrFail();
    $lot = Lot::query()->findOrFail($this->movement->lot_id);

    expect(Gate::forUser($inventory)->allows('view_cost'))->toBeFalse()
        ->and(array_keys($lot->toArray()))->not->toContain('unit_cost_cents')
        ->and(array_keys($balance->toArray()))->not->toContain('unit_cost_cents');

    $movement = StockMovement::query()->findOrFail($this->movement->getKey());

    expect(array_keys($movement->toArray()))->not->toContain('unit_cost_cents', 'total_cost_cents');
});

it('keeps cost in the toArray of a lot for a user who can see it', function () {
    $this->actingAs(userWithRole('accountant'));
    $lot = Lot::query()->findOrFail($this->movement->lot_id);

    expect(array_keys($lot->toArray()))->toContain('unit_cost_cents');
});

it('leaves cost out of the stock on hand export for the inventory role', function () {
    $balances = StockBalance::query()->with(['product', 'lot', 'location'])->get();
    $exporter = app(StockExportService::class);

    $inventoryCsv = csvContent($exporter->csv(userWithRole('inventory'), 'stock.csv', $exporter->stockOnHandColumns(), $balances));
    $managerCsv = csvContent($exporter->csv(userWithRole('manager'), 'stock.csv', $exporter->stockOnHandColumns(), $balances));

    expect($inventoryCsv)->not->toContain('Unit cost')
        ->and($inventoryCsv)->not->toContain('Value')
        ->and($inventoryCsv)->toContain('On hand')
        ->and($managerCsv)->toContain('Unit cost')
        ->and($managerCsv)->toContain('750');
});

it('leaves cost out of the movement export for the inventory role', function () {
    $movements = StockMovement::query()->with(['product', 'lot', 'user', 'fromLocation', 'toLocation'])->get();
    $exporter = app(StockExportService::class);

    $csv = csvContent($exporter->csv(userWithRole('inventory'), 'ledger.csv', $exporter->movementColumns(), $movements));

    expect($csv)->not->toContain('Unit cost')
        ->and($csv)->not->toContain('Total cost')
        ->and($csv)->toContain('Movement ID');
});

it('limits an inventory user to balances in the home warehouse', function () {
    $home = Warehouse::factory()->create();
    $inventory = userWithRole('inventory', ['home_warehouse_id' => $home->getKey()]);
    $access = app(WarehouseAccessService::class);

    expect($access->visibleWarehouseIds($inventory))->toBe([(int) $home->getKey()])
        ->and($access->visibleWarehouseIds(userWithRole('seller')))->toBeNull()
        ->and($access->visibleWarehouseIds(ownerUser()))->toBeNull();

    $scoped = $access->scopeToVisibleWarehouses(StockBalance::query(), $inventory)->count();

    expect($scoped)->toBe(0);
});

it('lets the warehouse record access follow the owner pass-through', function () {
    expect(Gate::forUser($this->owner)->allows('scope_all_warehouses'))->toBeTrue();
});

it('does not expose any cost on a pallet', function () {
    $pallet = Pallet::factory()->create(['warehouse_id' => $this->warehouse->getKey()]);

    expect(array_keys($pallet->toArray()))->not->toContain('unit_cost_cents');
});

function csvContent(StreamedResponse $response): string
{
    ob_start();
    $response->sendContent();

    return (string) ob_get_clean();
}
