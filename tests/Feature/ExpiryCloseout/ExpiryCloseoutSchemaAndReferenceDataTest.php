<?php

use App\Enums\ApprovalRuleKey;
use App\Models\ApprovalRule;
use App\Models\DocumentSequence;
use App\Models\MarkdownRule;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoleApprovalLimit;
use App\Support\Permissions\PermissionRegistry;
use Database\Seeders\ExpiryCloseoutReferenceSeeder;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/ExpiryCloseoutFixtures.php';

/*
| Schema conventions for the Phase 08 tables, reference data that survives a re-run, and the permission matrix each role
| is granted (what a role may see and decide is what the screens and services enforce).
*/

const EXPIRY_CLOSEOUT_TABLES = [
    'lot_stage_histories',
    'closeout_reviews',
    'closeout_review_lines',
    'lot_markdowns',
    'nrv_writedowns',
    'recalls',
    'recall_lots',
    'recall_customers',
];

it('gives every Phase 08 table soft deletes and nullable business columns', function (string $table): void {
    expect(Schema::hasColumn($table, 'deleted_at'))->toBeTrue();

    $required = collect(Schema::getColumns($table))
        ->reject(fn (array $column): bool => in_array($column['name'], ['id', 'created_at', 'updated_at', 'deleted_at'], true))
        ->reject(fn (array $column): bool => $column['nullable'])
        ->pluck('name')
        ->all();

    expect($required)->toBe([]);
})->with(EXPIRY_CLOSEOUT_TABLES);

it('reruns the reference data without duplicating rows or resetting a changed limit', function (): void {
    ecReferenceData();

    $accountant = Role::query()->where('name', 'accountant')->firstOrFail();
    $limit = RoleApprovalLimit::query()->where('role_id', $accountant->getKey())->where('rule_key', ApprovalRuleKey::NrvWritedown->value)->firstOrFail();
    $limit->forceFill(['max_value_cents' => 250000])->save();

    $before = [
        'permissions' => Permission::query()->count(),
        'approval_rules' => ApprovalRule::query()->count(),
        'markdown_rules' => MarkdownRule::query()->count(),
        'sequences' => DocumentSequence::query()->count(),
        'limits' => RoleApprovalLimit::query()->count(),
    ];

    (new ExpiryCloseoutReferenceSeeder)->run(app(PermissionRegistry::class));
    (new ExpiryCloseoutReferenceSeeder)->run(app(PermissionRegistry::class));

    expect([
        'permissions' => Permission::query()->count(),
        'approval_rules' => ApprovalRule::query()->count(),
        'markdown_rules' => MarkdownRule::query()->count(),
        'sequences' => DocumentSequence::query()->count(),
        'limits' => RoleApprovalLimit::query()->count(),
    ])->toBe($before)
        ->and((int) $limit->refresh()->max_value_cents)->toBe(250000);
});

it('seeds the document prefixes for closeout reviews, NRV write-downs and recalls', function (): void {
    ecReferenceData();

    expect(DocumentSequence::query()->whereIn('document_type', ['closeout_review', 'nrv_writedown', 'recall'])->count())->toBe(3);
});

/**
 * @return array<string, array<int, string>>
 */
function ecExpectedGrants(): array
{
    return [
        'manager' => ['view_expiry_dashboard', 'view_any_closeout_review', 'decide_closeout_review', 'apply_lot_markdown', 'move_lot_to_closeout', 'view_any_recall', 'create_recall', 'notify_recall_customers', 'close_recall', 'view_lot_trace'],
        'inventory' => ['view_expiry_dashboard', 'view_any_recall', 'view_lot_trace'],
        'accountant' => ['view_expiry_dashboard', 'view_lot_trace', 'view_any_recall', 'view_any_nrv_writedown', 'approve_nrv_writedown'],
        'cpa' => ['view_expiry_dashboard', 'view_lot_trace', 'view_any_nrv_writedown'],
    ];
}

it('grants each role the Phase 08 permissions the matrix gives it', function (string $role, string $permission): void {
    ecReferenceData();

    expect(Role::query()->where('name', $role)->firstOrFail()->hasPermissionTo($permission))->toBeTrue();
})->with(function (): array {
    return collect(ecExpectedGrants())
        ->flatMap(fn (array $permissions, string $role): array => array_map(fn (string $permission): array => [$role, $permission], $permissions))
        ->values()
        ->all();
});

it('withholds the Phase 08 decisions from roles that must not make them', function (string $role, string $permission): void {
    ecReferenceData();

    expect(Role::query()->where('name', $role)->firstOrFail()->hasPermissionTo($permission))->toBeFalse();
})->with([
    ['seller', 'view_expiry_dashboard'],
    ['seller', 'decide_closeout_review'],
    ['inventory', 'decide_closeout_review'],
    ['inventory', 'approve_nrv_writedown'],
    ['inventory', 'correct_lot_expiry'],
    ['manager', 'approve_nrv_writedown'],
    ['manager', 'view_any_nrv_writedown'],
    ['cpa', 'approve_nrv_writedown'],
    ['cpa', 'create_recall'],
]);
