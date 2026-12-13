<?php

use App\Enums\ApprovalRuleKey;
use App\Filament\Pages\AccessReport;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ApprovalDelegations\Pages\ListApprovalDelegations;
use App\Filament\Resources\ApprovalRequests\Pages\ListApprovalRequests;
use App\Filament\Resources\ApprovalRequests\Pages\ViewApprovalRequest;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\ApprovalDelegation;
use App\Models\ApprovalRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Approvals\ApproverResolver;
use Livewire\Livewire;

/*
| Performance convention: every list page and every service that handles many rows gets a test here
| asserting its query count does not grow with the number of rows (see expectQueryCountToStayFlat).
*/

it('renders the users list without per-row queries', function () {
    $this->actingAs(ownerUser());
    userWithRole('seller');

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListUsers::class),
        fn () => User::factory()->count(15)->create()->each(fn (User $user) => $user->assignRole('seller')),
    );
});

it('renders the roles list with permission and user counts without per-row queries', function () {
    $this->actingAs(ownerUser());

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListRoles::class),
        fn () => Role::factory()->count(10)->create()->each(fn (Role $role) => $role->givePermissionTo('view_any_user')),
    );
});

it('renders the access report without per-row queries', function () {
    $this->actingAs(ownerUser());

    expectQueryCountToStayFlat(
        fn () => Livewire::test(AccessReport::class),
        fn () => User::factory()->count(15)->create()->each(fn (User $user) => $user->assignRole('manager')),
    );
});

it('renders the activity log without per-row queries', function () {
    $this->actingAs(ownerUser());
    User::factory()->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListActivityLogs::class),
        fn () => User::factory()->count(10)->create(),
    );
});

it('renders the delegations list without per-row queries', function () {
    $this->actingAs(ownerUser());
    ApprovalDelegation::factory()->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListApprovalDelegations::class),
        fn () => ApprovalDelegation::factory()->count(10)->create(),
    );
});

it('renders the approval requests list with decision actions without per-row queries', function () {
    $requester = userWithRole('seller');
    $this->actingAs(userWithRole('manager'));

    ApprovalRequest::factory()->count(3)->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListApprovalRequests::class),
        fn () => ApprovalRequest::factory()->count(15)->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create(),
    );
});

it('renders one approval request with a bounded number of queries', function () {
    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy(userWithRole('seller'))->valueOf(50_000)->create();
    $this->actingAs(userWithRole('manager'));

    expectQueryCountAtMost(30, fn () => Livewire::test(ViewApprovalRequest::class, ['record' => $request->getRouteKey()]));
});

it('resolves approvers without per-user queries', function () {
    $requester = userWithRole('seller');
    userWithRole('manager');

    expectQueryCountToStayFlat(
        fn () => app(ApproverResolver::class)->resolve(ApprovalRuleKey::PurchaseOrderOverValue, 500_000, null, $requester->id),
        fn () => User::factory()->count(12)->create()->each(fn (User $user) => $user->assignRole('manager')),
    );
});

it('builds an approver decision scope without per-delegation queries', function () {
    $delegate = userWithRole('seller');
    $window = ['delegate_id' => $delegate->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()];
    ApprovalDelegation::factory()->create($window);

    expectQueryCountToStayFlat(
        fn () => app(ApproverResolver::class)->decisionScopeFor($delegate->fresh()),
        fn () => ApprovalDelegation::factory()->count(8)->create($window),
    );
});
