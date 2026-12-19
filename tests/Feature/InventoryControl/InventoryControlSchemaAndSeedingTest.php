<?php

use App\Models\ApprovalRule;
use App\Models\DocumentSequence;
use App\Models\Role;
use App\Services\Numbering\DocumentNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/InventoryControlFixtures.php';

/*
| Phase 07 tables follow the house schema rules, the reference data is idempotent and the role matrix holds.
*/

it('gives every inventory control table a deleted_at column and nullable business columns', function (string $table): void {
    expect(Schema::hasColumn($table, 'deleted_at'))->toBeTrue();

    $protected = ['id', 'created_at', 'updated_at', 'deleted_at'];

    $required = collect(Schema::getColumns($table))
        ->reject(fn (array $column): bool => in_array($column['name'], $protected, true))
        ->reject(fn (array $column): bool => $column['nullable'])
        ->pluck('name')
        ->all();

    expect($required)->toBe([]);
})->with([
    'stock_counts',
    'stock_count_assignments',
    'stock_count_lines',
    'stock_adjustments',
    'stock_adjustment_lines',
    'transfers',
    'transfer_lines',
    'unit_conversions',
    'kit_components',
    'kit_builds',
    'kit_build_lines',
    'disposals',
    'disposal_lines',
    'replenishment_tasks',
    'product_abc_classes',
]);

it('keeps the reference data as it was when the reference seeder runs again', function (): void {
    icReferenceData();

    $ruleCount = ApprovalRule::query()->count();
    $reasonCount = DB::table('reason_codes')->count();
    $permissionCount = DB::table('permissions')->count();
    $numberBefore = app(DocumentNumberService::class)->next('stock_count');

    icReferenceData();

    expect(ApprovalRule::query()->count())->toBe($ruleCount)
        ->and(DB::table('reason_codes')->count())->toBe($reasonCount)
        ->and(DB::table('permissions')->count())->toBe($permissionCount)
        ->and(app(DocumentNumberService::class)->next('stock_count'))->not->toBe($numberBefore);

    $sequence = DocumentSequence::query()->where('document_type', 'stock_count')->firstOrFail();
    expect((int) $sequence->next_number)->toBeGreaterThanOrEqual(3);
});

it('grants the inventory role the operational control permissions and withholds the approvals', function (): void {
    icReferenceData();
    $inventory = icUser('inventory');

    expect($inventory->can('record_stock_count'))->toBeTrue()
        ->and($inventory->can('create_stock_adjustment'))->toBeTrue()
        ->and($inventory->can('ship_transfer'))->toBeTrue()
        ->and($inventory->can('post_stock_count'))->toBeFalse()
        ->and($inventory->can('approve_stock_adjustment'))->toBeFalse()
        ->and($inventory->can('approve_stock_adjustment_over_value'))->toBeFalse()
        ->and($inventory->can('approve_count_variance'))->toBeFalse()
        ->and($inventory->can('approve_write_off'))->toBeFalse()
        ->and($inventory->can('manage_kits'))->toBeFalse();
});

it('lets the manager approve and post, and keeps the owner-only rules away from the manager', function (): void {
    icReferenceData();
    $manager = icUser('manager');

    expect($manager->can('post_stock_count'))->toBeTrue()
        ->and($manager->can('approve_stock_adjustment_over_value'))->toBeTrue()
        ->and($manager->can('approve_count_variance'))->toBeTrue()
        ->and($manager->can('approve_write_off'))->toBeTrue()
        ->and($manager->can('perform_replenishment'))->toBeTrue()
        ->and($manager->can('approve_bad_debt_write_off'))->toBeFalse();
});

it('gives the owner every control permission', function (): void {
    icReferenceData();
    $owner = ownerUser();

    expect($owner->can('post_stock_count'))->toBeTrue()
        ->and($owner->can('break_kit'))->toBeTrue()
        ->and($owner->can('approve_count_variance'))->toBeTrue();
});
