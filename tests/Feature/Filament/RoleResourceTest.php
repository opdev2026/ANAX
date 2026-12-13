<?php

use App\Enums\ApprovalRuleKey;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Models\Role;
use Livewire\Livewire;

it('lists roles with their permission counts', function () {
    $this->actingAs(ownerUser());

    Livewire::test(ListRoles::class)
        ->assertCanSeeTableRecords(Role::query()->get());
});

it('duplicates a role through the table action', function () {
    $this->actingAs(ownerUser());
    $source = Role::query()->where('name', 'manager')->firstOrFail();

    Livewire::test(ListRoles::class)
        ->callTableAction('duplicate', $source, data: ['name' => 'manager_two'])
        ->assertHasNoTableActionErrors();

    expect(Role::query()->where('name', 'manager_two')->exists())->toBeTrue();
});

it('refuses to delete a system role', function () {
    $owner = ownerUser();
    $system = Role::query()->where('name', 'seller')->firstOrFail();

    expect($owner->can('delete', $system))->toBeFalse();
});

it('keeps a role\'s permissions when it is saved unchanged', function () {
    $this->actingAs(ownerUser());
    $seller = Role::findByName('seller');
    $before = $seller->permissions()->pluck('name')->sort()->values()->all();

    Livewire::test(EditRole::class, ['record' => $seller->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($seller->permissions()->pluck('name')->sort()->values()->all())->toBe($before)->not->toBeEmpty();
});

it('updates permissions and approval limits from the edit form', function () {
    $this->actingAs(ownerUser());
    $role = Role::factory()->create(['name' => 'buyer']);

    Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
        ->fillForm(['permissions_users' => ['view_any_user', 'view_user']])
        ->set('data.approvalLimits', [
            'a' => ['rule_key' => ApprovalRuleKey::PurchaseOrderOverValue->value, 'max_value_cents' => '5000'],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $role->refresh();

    expect($role->permissions()->pluck('name')->sort()->values()->all())->toBe(['view_any_user', 'view_user'])
        ->and($role->approvalLimits()->value('max_value_cents'))->toBe(500_000);
});
