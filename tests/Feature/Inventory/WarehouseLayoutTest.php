<?php

use App\Enums\LocationType;
use App\Enums\StockStatus;
use App\Models\Location;
use App\Models\Warehouse;
use App\Models\Zone;
use App\Services\Inventory\InventoryException;
use App\Services\Inventory\WarehouseLayoutService;
use App\Services\Inventory\WarehouseService;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->owner = ownerUser();
    $this->warehouse = Warehouse::factory()->create();
    $this->layout = app(WarehouseLayoutService::class);
});

function binRange(array $overrides = []): array
{
    return [
        'aisle_from' => 'A',
        'aisle_to' => 'A',
        'rack_from' => '1',
        'rack_to' => '2',
        'level_from' => '1',
        'level_to' => '2',
        'bin_from' => '1',
        'bin_to' => '3',
        'type' => LocationType::Storage,
        ...$overrides,
    ];
}

it('creates every mandatory system location for a new warehouse', function () {
    foreach (array_keys(WarehouseLayoutService::SYSTEM_LOCATIONS) as $code) {
        expect(Location::query()->where('warehouse_id', $this->warehouse->getKey())->where('code', $code)->where('is_system', true)->exists())
            ->toBeTrue("Missing {$code}");
    }

    expect($this->warehouse->systemLocation(LocationType::Counter)?->code)->toBe('CTR')
        ->and($this->warehouse->systemLocation(LocationType::Quarantine)?->allowed_status)->toBe(StockStatus::Quarantine);

    $this->layout->ensureSystemLocations($this->warehouse);

    expect(Location::query()->where('warehouse_id', $this->warehouse->getKey())->where('is_system', true)->count())
        ->toBe(count(WarehouseLayoutService::SYSTEM_LOCATIONS));
});

it('generates bins as aisle-rack-level-bin codes', function () {
    $result = $this->layout->generateLocations($this->owner, $this->warehouse, binRange());

    expect($result)->toBe(['created' => 12, 'skipped' => 0]);

    $codes = Location::query()->where('warehouse_id', $this->warehouse->getKey())->where('is_system', false)->orderBy('code')->pluck('code')->all();

    expect($codes)->toContain('A-01-01-01', 'A-02-02-03')
        ->and(Location::query()->where('code', 'A-01-01-01')->value('barcode'))->toBe(strtoupper($this->warehouse->code.'-A-01-01-01'));
});

it('skips codes that already exist when a range is generated again', function () {
    $this->layout->generateLocations($this->owner, $this->warehouse, binRange());

    expect($this->layout->generateLocations($this->owner, $this->warehouse, binRange(['bin_to' => '4'])))
        ->toBe(['created' => 4, 'skipped' => 12]);
});

it('gives generated bins a pick sequence after the existing ones', function () {
    $this->layout->generateLocations($this->owner, $this->warehouse, binRange(['bin_to' => '1', 'rack_to' => '1', 'level_to' => '1']));
    $this->layout->generateLocations($this->owner, $this->warehouse, binRange(['bin_to' => '2', 'rack_to' => '1', 'level_to' => '1', 'rack_from' => '1']));

    expect(Location::query()->where('code', 'A-01-01-02')->value('pick_sequence'))->toBeGreaterThan(1);
});

it('accepts a letter range for aisles and refuses a reversed range', function () {
    $result = $this->layout->generateLocations($this->owner, $this->warehouse, binRange(['aisle_from' => 'A', 'aisle_to' => 'B', 'rack_to' => '1', 'level_to' => '1', 'bin_to' => '1']));

    expect($result['created'])->toBe(2)
        ->and(Location::query()->where('code', 'B-01-01-01')->exists())->toBeTrue();

    expect(fn () => $this->layout->generateLocations($this->owner, $this->warehouse, binRange(['rack_from' => '5', 'rack_to' => '2'])))
        ->toThrow(InventoryException::class, 'rack range is invalid');
});

it('refuses a range larger than the per-run limit', function () {
    expect(fn () => $this->layout->generateLocations($this->owner, $this->warehouse, binRange([
        'rack_from' => '1',
        'rack_to' => '99',
        'level_from' => '1',
        'level_to' => '99',
        'bin_from' => '1',
        'bin_to' => '99',
    ])))->toThrow(InventoryException::class, 'at most 2000');
});

it('needs generate_locations to create bins', function () {
    expect(fn () => $this->layout->generateLocations(userWithRole('seller'), $this->warehouse, binRange()))
        ->toThrow(AuthorizationException::class);
});

it('puts generated bins in their zone and carries pick-face and capacity settings', function () {
    $zone = Zone::factory()->create(['warehouse_id' => $this->warehouse->getKey(), 'code' => 'A']);

    $this->layout->generateLocations($this->owner, $this->warehouse, binRange([
        'zone_id' => $zone->getKey(),
        'type' => LocationType::PickFace,
        'is_pick_face' => true,
        'capacity_pallets' => 2,
    ]));

    $bin = Location::query()->where('code', 'A-01-01-01')->firstOrFail();

    expect($bin->zone_id)->toBe($zone->getKey())
        ->and($bin->is_pick_face)->toBeTrue()
        ->and($bin->capacity_pallets)->toBe(2)
        ->and($bin->type)->toBe(LocationType::PickFace);
});

it('keeps exactly one default warehouse', function () {
    $service = app(WarehouseService::class);

    $second = $service->create($this->owner, ['code' => 'EAST', 'name' => 'East', 'timezone' => 'America/Los_Angeles', 'is_default' => true]);

    expect($second->is_default)->toBeTrue()
        ->and($this->warehouse->refresh()->is_default)->toBeFalse()
        ->and(Warehouse::query()->default()->count())->toBe(1);
});

it('makes a warehouse the default when none exists and keeps the default when another is created without the flag', function () {
    Warehouse::query()->update(['is_default' => false]);
    $service = app(WarehouseService::class);

    $first = $service->create($this->owner, ['code' => 'ONLY', 'name' => 'Only']);
    $second = $service->create($this->owner, ['code' => 'NEXT', 'name' => 'Next']);

    expect($first->is_default)->toBeTrue()
        ->and($second->is_default)->toBeFalse()
        ->and($first->refresh()->is_default)->toBeTrue();
});
