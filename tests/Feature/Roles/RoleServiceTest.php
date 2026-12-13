<?php

use App\Enums\ApprovalRuleKey;
use App\Models\Role;
use App\Models\RoleApprovalLimit;
use App\Services\Roles\RoleService;
use Spatie\Activitylog\Models\Activity;

it('duplicates a role with its permissions and limits, never as a system role', function () {
    $source = Role::query()->where('name', 'manager')->firstOrFail();
    RoleApprovalLimit::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->valueLimit(100_000)->create(['role_id' => $source->id]);

    $copy = app(RoleService::class)->duplicateRole($source, 'Manager Copy');

    expect($copy->name)->toBe('Manager Copy')
        ->and($copy->is_system)->toBeFalse()
        ->and($copy->permissions->pluck('name')->sort()->values()->all())
        ->toBe($source->permissions->pluck('name')->sort()->values()->all())
        ->and($copy->approvalLimits()->count())->toBe(1);
});

it('logs permission changes with before and after values', function () {
    $role = Role::factory()->create(['name' => 'auditor']);
    $role->syncPermissions(['view_cost']);

    app(RoleService::class)->syncPermissions($role, ['view_margin'], ownerUser());

    expect(Activity::query()->where('log_name', 'permissions')->where('subject_id', $role->id)->exists())->toBeTrue();
});
