<?php

use App\Enums\ApprovalRuleKey;
use App\Enums\UserStatus;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Role;
use App\Models\User;
use Livewire\Livewire;

it('lists users for an owner, newest first', function () {
    $owner = ownerUser();
    $users = User::factory()->count(3)->create();

    $this->actingAs($owner);

    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords($users->sortByDesc('id')->values())
        ->assertCanSeeTableRecords([$owner]);
});

it('denies the users list to a seller', function () {
    $this->actingAs(userWithRole('seller'))
        ->get('/admin/users')
        ->assertForbidden();
});

it('invites a user from the create form with roles', function () {
    $owner = ownerUser();
    $this->actingAs($owner);

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Invited Person',
            'email' => 'invited.person@example.test',
            'roles' => [Role::query()->where('name', 'seller')->value('id')],
            'status' => UserStatus::Invited->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(User::query()->where('email', 'invited.person@example.test')->first()?->hasRole('seller'))->toBeTrue();
});

it('does not save a PIN for a user who is not a cashier', function () {
    $this->actingAs(ownerUser());

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Not A Cashier',
            'email' => 'not.cashier@example.test',
            'roles' => [Role::query()->where('name', 'seller')->value('id')],
            'pos_pin' => '4321',
            'status' => UserStatus::Invited->value,
        ])
        ->call('create');

    expect(User::query()->where('email', 'not.cashier@example.test')->value('pos_pin'))->toBeNull();
});

it('deactivates a user from the table action', function () {
    $owner = ownerUser();
    $seller = userWithRole('seller');

    $this->actingAs($owner);

    Livewire::test(ListUsers::class)
        ->callTableAction('deactivate', $seller, data: ['reassign_to' => null])
        ->assertHasNoTableActionErrors();

    expect($seller->fresh()->status)->toBe(UserStatus::Deactivated);
});

it('saves approval limits entered in dollars as cents, once per rule', function () {
    $this->actingAs(ownerUser());

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Limited Approver',
            'email' => 'limited.approver@example.test',
            'roles' => [Role::query()->where('name', 'manager')->value('id')],
        ])
        ->set('data.approvalLimits', [
            'a' => ['rule_key' => ApprovalRuleKey::PurchaseOrderOverValue->value, 'max_value_cents' => '1250.50', 'max_percent' => '40'],
            'b' => ['rule_key' => ApprovalRuleKey::DiscountOverLimit->value, 'max_value_cents' => '999', 'max_percent' => '15'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $limits = User::query()->where('email', 'limited.approver@example.test')->firstOrFail()
        ->approvalLimits()->orderBy('id')->get(['rule_key', 'max_value_cents', 'max_percent']);

    expect($limits)->toHaveCount(2)
        ->and($limits[0]->rule_key)->toBe(ApprovalRuleKey::PurchaseOrderOverValue)
        ->and($limits[0]->max_value_cents)->toBe(125_050)
        ->and($limits[0]->max_percent)->toBeNull()
        ->and($limits[1]->rule_key)->toBe(ApprovalRuleKey::DiscountOverLimit)
        ->and($limits[1]->max_value_cents)->toBeNull()
        ->and((float) $limits[1]->max_percent)->toBe(15.0);
});

it('shows stored cents as dollars and keeps them on edit', function () {
    $this->actingAs(ownerUser());
    $user = userWithRole('manager');
    $user->approvalLimits()->create(['rule_key' => ApprovalRuleKey::WriteOff->value, 'max_value_cents' => 20_000]);

    $component = Livewire::test(EditUser::class, ['record' => $user->getRouteKey()]);

    expect((float) collect($component->get('data.approvalLimits'))->first()['max_value_cents'])->toBe(200.0);

    $component->call('save')->assertHasNoFormErrors();

    expect($user->approvalLimits()->value('max_value_cents'))->toBe(20_000)
        ->and($user->approvalLimits()->count())->toBe(1);
});

it('saves a PIN for a cashier', function () {
    $this->actingAs(ownerUser());

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Real Cashier',
            'email' => 'real.cashier@example.test',
            'roles' => [Role::query()->where('name', 'cashier')->value('id')],
            'pos_pin' => '4321',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $pin = User::query()->where('email', 'real.cashier@example.test')->value('pos_pin');

    expect($pin)->not->toBeNull()->not->toBe('4321');
});

it('drops login hours that were hidden by turning the restriction off', function () {
    $this->actingAs(ownerUser());
    $user = userWithRole('seller', ['login_hours_start' => '08:00:00', 'login_hours_end' => '17:00:00']);

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['restrict_login_hours' => false, 'login_hours_start' => '09:00', 'login_hours_end' => '18:00'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->fresh())
        ->login_hours_start->toBeNull()
        ->login_hours_end->toBeNull();
});

it('keeps a cashier\'s PIN when the user is saved without entering a new one', function () {
    $this->actingAs(ownerUser());
    $cashier = userWithRole('cashier', ['pos_pin' => '2468']);
    $storedPin = $cashier->fresh()->pos_pin;

    $component = Livewire::test(EditUser::class, ['record' => $cashier->getRouteKey()]);

    expect($component->get('data.pos_pin'))->toBeNull();

    $component->call('save')->assertHasNoFormErrors();

    expect($cashier->fresh()->pos_pin)->toBe($storedPin);
});

it('can cancel a pending invitation by deactivating the invited user', function () {
    $this->actingAs(ownerUser());
    $invited = User::factory()->invited()->create();

    Livewire::test(ListUsers::class)
        ->assertTableActionVisible('deactivate', $invited)
        ->assertTableActionHidden('forcePasswordReset', $invited)
        ->callTableAction('deactivate', $invited, data: ['reassign_to' => null])
        ->assertHasNoTableActionErrors()
        ->assertTableActionHidden('deactivate', $invited);

    expect($invited->fresh()->status)->toBe(UserStatus::Deactivated);
});
