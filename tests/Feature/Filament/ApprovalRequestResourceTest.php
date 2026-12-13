<?php

use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Filament\Resources\ApprovalRequests\Pages\ListApprovalRequests;
use App\Filament\Resources\ApprovalRequests\Pages\ViewApprovalRequest;
use App\Models\ApprovalRequest;
use Livewire\Livewire;

it('approves a request from the list table', function () {
    $requester = userWithRole('seller');
    $approver = userWithRole('manager');
    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create();

    $this->actingAs($approver);

    Livewire::test(ListApprovalRequests::class)
        ->callTableAction('approve', $request)
        ->assertHasNoTableActionErrors();

    expect($request->fresh()->status)->toBe(ApprovalStatus::Approved);
});

it('rejects a request only with a reason from the list table', function () {
    $requester = userWithRole('seller');
    $approver = userWithRole('manager');
    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create();

    $this->actingAs($approver);

    Livewire::test(ListApprovalRequests::class)
        ->callTableAction('reject', $request, data: ['reason' => ''])
        ->assertHasTableActionErrors(['reason']);

    expect($request->fresh()->status)->toBe(ApprovalStatus::Pending);
});

it('shows only the requests awaiting the signed-in approver by default', function () {
    $requester = userWithRole('seller');
    $approver = userWithRole('manager');
    $mine = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create();
    $own = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($approver)->valueOf(50_000)->create();

    $this->actingAs($approver);

    Livewire::test(ListApprovalRequests::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$own]);
});

it('updates the view page after approving, hiding the decision actions', function () {
    $requester = userWithRole('seller');
    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create();
    $this->actingAs(userWithRole('manager'));

    Livewire::test(ViewApprovalRequest::class, ['record' => $request->getRouteKey()])
        ->assertActionVisible('approve')
        ->callAction('approve')
        ->assertActionHidden('approve')
        ->assertActionHidden('reject')
        ->assertSee(ApprovalStatus::Approved->getLabel());
});

it('updates the view page after rejecting, hiding the decision actions', function () {
    $requester = userWithRole('seller');
    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create();
    $this->actingAs(userWithRole('manager'));

    Livewire::test(ViewApprovalRequest::class, ['record' => $request->getRouteKey()])
        ->callAction('reject', data: ['reason' => 'Over budget'])
        ->assertActionHidden('approve')
        ->assertActionHidden('reject');
});
