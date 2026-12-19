<?php

use App\Models\DocumentSequence;
use Spatie\Permission\Models\Role;

/**
 * Databases created before Phase 05 never ran the purchasing seeders, so the migration must add the purchase order
 * and vendor deposit sequences, the approval rule, and the purchasing permissions, without touching what exists.
 */
function runPurchasingReferenceDataMigration(): void
{
    $migration = require database_path('migrations/2026_12_19_161738_seed_purchasing_reference_data.php');
    $migration->up();
}

it('adds the purchasing sequences and the missing role permissions to an older database', function (): void {
    DocumentSequence::query()->whereIn('document_type', ['purchase_order', 'vendor_deposit'])->forceDelete();
    Role::query()->where('name', 'manager')->sole()->revokePermissionTo('view_reorder_suggestions');

    runPurchasingReferenceDataMigration();

    expect(DocumentSequence::query()->whereIn('document_type', ['purchase_order', 'vendor_deposit'])->count())->toBe(2)
        ->and(Role::query()->where('name', 'manager')->sole()->hasPermissionTo('view_reorder_suggestions'))->toBeTrue();
});

it('keeps existing counters and role permissions when run again', function (): void {
    runPurchasingReferenceDataMigration();
    DocumentSequence::query()->where('document_type', 'vendor_deposit')->update(['next_number' => 42]);
    $manager = Role::query()->where('name', 'manager')->sole();
    $permissionCount = $manager->permissions()->count();

    runPurchasingReferenceDataMigration();

    expect(DocumentSequence::query()->where('document_type', 'vendor_deposit')->value('next_number'))->toBe(42)
        ->and($manager->fresh()->permissions()->count())->toBe($permissionCount);
});
