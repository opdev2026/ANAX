<?php

use App\Enums\ApprovalRuleKey;
use App\Models\ApprovalRule;
use App\Models\DocumentSequence;
use App\Models\Permission;
use App\Models\ReasonCode;
use App\Models\Role;
use App\Models\User;
use App\Support\Permissions\PermissionRegistry;
use Database\Seeders\ApprovalRulesSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DocumentSequenceSeeder;
use Database\Seeders\ReasonCodeSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Gate;

it('gives each seeded role exactly the permissions of the matrix', function () {
    $registry = app(PermissionRegistry::class);

    foreach ($registry->matrix() as $roleName => $expected) {
        $granted = Role::query()->where('name', $roleName)->firstOrFail()->permissions->pluck('name')->sort()->values()->all();

        expect($granted)->toBe(collect($expected)->unique()->sort()->values()->all(), "Role {$roleName}");
    }
});

it('seeds every registry permission', function () {
    $registry = app(PermissionRegistry::class);

    expect(Permission::query()->pluck('name')->all())
        ->toContain(...$registry->allPermissions());
});

it('lets the owner pass any gate', function () {
    $owner = ownerUser();

    expect(Gate::forUser($owner)->allows('some_ability_nobody_defined'))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('access_panel_driver'))->toBeTrue();
});

it('flags system roles and new-device alerts from the registry', function () {
    expect(Role::query()->where('name', 'owner')->firstOrFail())
        ->is_system->toBeTrue()
        ->alert_on_new_device->toBeTrue();

    expect(Role::query()->where('name', 'seller')->firstOrFail())
        ->is_system->toBeTrue()
        ->alert_on_new_device->toBeFalse();
});

it('is idempotent when the roles seeder runs again', function () {
    $permissionCount = Permission::query()->count();
    $roleCount = Role::query()->count();

    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Permission::query()->count())->toBe($permissionCount)
        ->and(Role::query()->count())->toBe($roleCount);
});

it('seeds one approval rule per approval rule key', function () {
    $this->seed(ApprovalRulesSeeder::class);

    expect(ApprovalRule::query()->count())->toBe(count(ApprovalRuleKey::cases()));
});

it('seeds reason codes and document sequences', function () {
    $this->seed([ReasonCodeSeeder::class, DocumentSequenceSeeder::class]);

    expect(ReasonCode::query()->count())->toBeGreaterThan(0)
        ->and(DocumentSequence::query()->where('document_type', 'purchase_order')->value('prefix'))->toBe('PO');
});

it('creates the local owner account from the database seeder', function () {
    $this->seed(DatabaseSeeder::class);

    $owner = User::query()->where('email', 'owner@example.test')->firstOrFail();

    expect($owner->hasRole('owner'))->toBeTrue()
        ->and($owner->isActive())->toBeTrue()
        ->and(password_verify('password', $owner->password))->toBeTrue();
});
