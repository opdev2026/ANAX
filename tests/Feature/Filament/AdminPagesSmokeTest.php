<?php

use App\Enums\ApprovalRuleKey;
use App\Models\ApprovalDelegation;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRule;
use App\Models\DocumentSequence;
use App\Models\ReasonCode;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ApprovalRulesSeeder;
use Spatie\Activitylog\Models\Activity;

/*
| Every admin page renders for the owner. Catches broken schemas, columns and settings pages
| that have no dedicated test.
*/

beforeEach(function () {
    $this->seed(ApprovalRulesSeeder::class);
    $owner = User::factory()->withAppAuthentication()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner->refresh());
});

it('renders every admin index and form page', function (string $routeName) {
    $this->get(route($routeName))->assertOk();
})->with([
    'filament.admin.pages.dashboard',
    'filament.admin.pages.access-report',
    'filament.admin.pages.manage-approval-settings',
    'filament.admin.pages.manage-company-settings',
    'filament.admin.pages.manage-security-settings',
    'filament.admin.resources.activity-logs.index',
    'filament.admin.resources.approval-delegations.index',
    'filament.admin.resources.approval-delegations.create',
    'filament.admin.resources.approval-requests.index',
    'filament.admin.resources.approval-rules.index',
    'filament.admin.resources.document-sequences.index',
    'filament.admin.resources.reason-codes.index',
    'filament.admin.resources.reason-codes.create',
    'filament.admin.resources.roles.index',
    'filament.admin.resources.roles.create',
    'filament.admin.resources.users.index',
    'filament.admin.resources.users.create',
]);

it('sends an owner without an authenticator app to set one up first', function () {
    $this->actingAs(ownerUser())
        ->get(route('filament.admin.resources.users.index'))
        ->assertRedirect(route('filament.admin.auth.profile'));
});

it('renders every admin record page', function (string $routeName, Closure $record) {
    $this->get(route($routeName, ['record' => $record()]))->assertOk();
})->with([
    'activity log view' => ['filament.admin.resources.activity-logs.view', fn () => Activity::query()->firstOrFail()],
    'delegation edit' => ['filament.admin.resources.approval-delegations.edit', fn () => ApprovalDelegation::factory()->create()],
    'approval request view' => ['filament.admin.resources.approval-requests.view', fn () => ApprovalRequest::factory()->forRule(ApprovalRuleKey::WriteOff)->requestedBy(userWithRole('seller'))->create()],
    'approval rule edit' => ['filament.admin.resources.approval-rules.edit', fn () => ApprovalRule::query()->firstOrFail()],
    'document sequence edit' => ['filament.admin.resources.document-sequences.edit', fn () => DocumentSequence::factory()->create()],
    'reason code edit' => ['filament.admin.resources.reason-codes.edit', fn () => ReasonCode::factory()->create()],
    'role view' => ['filament.admin.resources.roles.view', fn () => Role::findByName('manager')],
    'role edit' => ['filament.admin.resources.roles.edit', fn () => Role::findByName('manager')],
    'user view' => ['filament.admin.resources.users.view', fn () => userWithRole('cashier')],
    'user edit' => ['filament.admin.resources.users.edit', fn () => userWithRole('cashier')],
]);
