<?php

use App\Models\DocumentSequence;
use App\Models\Location;
use App\Models\Warehouse;

/**
 * Databases created before Phase 04 never ran the inventory seeders, so the migration must add the lot and pallet
 * sequences, a default warehouse and its system locations, without touching what already exists.
 */
function runInventoryReferenceDataMigration(): void
{
    $migration = require database_path('migrations/2026_12_19_100012_seed_inventory_reference_data.php');
    $migration->up();
}

it('adds the sequences, a default warehouse and its system locations to an older database', function (): void {
    Location::query()->forceDelete();
    Warehouse::query()->forceDelete();
    DocumentSequence::query()->whereIn('document_type', ['lot', 'pallet'])->forceDelete();

    runInventoryReferenceDataMigration();

    $warehouse = Warehouse::query()->sole();

    expect(DocumentSequence::query()->whereIn('document_type', ['lot', 'pallet'])->count())->toBe(2)
        ->and($warehouse->code)->toBe('MAIN')
        ->and($warehouse->is_default)->toBeTrue()
        ->and(Location::query()->where('warehouse_id', $warehouse->getKey())->where('is_system', true)->pluck('code')->all())
        ->toContain('RCV', 'QUA', 'DMG', 'EXP', 'TRANSIT');
});

it('keeps existing warehouses, locations and sequence counters when run again', function (): void {
    runInventoryReferenceDataMigration();
    $warehouse = Warehouse::query()->default()->sole();
    $warehouse->forceFill(['name' => 'Owner renamed'])->save();
    DocumentSequence::query()->where('document_type', 'lot')->update(['next_number' => 77]);
    $locations = Location::query()->count();

    runInventoryReferenceDataMigration();

    expect(Warehouse::query()->count())->toBe(1)
        ->and(Warehouse::query()->sole()->name)->toBe('Owner renamed')
        ->and(Location::query()->count())->toBe($locations)
        ->and(DocumentSequence::query()->where('document_type', 'lot')->value('next_number'))->toBe(77);
});
