<?php

use App\Enums\ApprovalChannel;
use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Events\ApprovalDecided;
use App\Models\ApprovalRequest;
use App\Models\UserApprovalLimit;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\ApprovalService;
use Database\Seeders\ApprovalRulesSeeder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->approvals = app(ApprovalService::class);
});

it('creates an approval request and notifies eligible approvers', function () {
    $requester = userWithRole('seller');
    $approver = userWithRole('manager');

    $request = $this->approvals->request(
        $requester,
        ApprovalRuleKey::PurchaseOrderOverValue,
        $requester,
        50_000,
        null,
        ['note' => 'test'],
    );

    expect($request->status)->toBe(ApprovalStatus::Pending)
        ->and($request->requested_by)->toBe($requester->id)
        ->and(DatabaseNotification::query()->where('notifiable_id', $approver->id)->exists())->toBeTrue();
});

it('approves a pending request and dispatches the decided event', function () {
    Event::fake([ApprovalDecided::class]);

    $requester = userWithRole('seller');
    $approver = userWithRole('manager');
    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create();

    $this->approvals->approve($request, $approver);

    expect($request->fresh()->status)->toBe(ApprovalStatus::Approved)
        ->and($request->fresh()->decided_by)->toBe($approver->id)
        ->and($request->fresh()->channel)->toBe(ApprovalChannel::Notification);

    Event::assertDispatched(ApprovalDecided::class);
});

it('rejects a request only with a reason', function () {
    $requester = userWithRole('seller');
    $approver = userWithRole('manager');
    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create();

    $this->approvals->reject($request, $approver, '');
})->throws(ApprovalException::class);

it('rejects with a reason and records it', function () {
    $requester = userWithRole('seller');
    $approver = userWithRole('manager');
    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create();

    $this->approvals->reject($request, $approver, 'Too expensive');

    expect($request->fresh()->status)->toBe(ApprovalStatus::Rejected)
        ->and($request->fresh()->decision_reason)->toBe('Too expensive');
});

it('blocks self approval', function () {
    $manager = userWithRole('manager');
    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($manager)->valueOf(50_000)->create();

    $this->approvals->approve($request, $manager);
})->throws(ApprovalException::class);

it('blocks an approver whose limit does not cover the value', function () {
    $requester = userWithRole('seller');
    $approver = userWithRole('manager');
    UserApprovalLimit::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->valueLimit(10_000)->create(['user_id' => $approver->id]);
    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create();

    $this->approvals->approve($request, $approver);
})->throws(ApprovalException::class);

it('blocks deciding an already decided request', function () {
    $requester = userWithRole('seller');
    $approver = userWithRole('manager');
    $request = ApprovalRequest::factory()->approved()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->create();

    $this->approvals->approve($request, $approver);
})->throws(ApprovalException::class);

it('approves with the correct approver PIN and rejects a wrong one', function () {
    $requester = userWithRole('seller');
    $cashier = userWithRole('manager', ['pos_pin' => '1234']);
    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create();

    expect(fn () => $this->approvals->approveWithPin($request, $cashier, '9999'))
        ->toThrow(ApprovalException::class);

    $this->approvals->approveWithPin($request, $cashier, '1234');

    expect($request->fresh()->status)->toBe(ApprovalStatus::Approved)
        ->and($request->fresh()->channel)->toBe(ApprovalChannel::Pin);
});

it('escalates overdue pending requests to the escalation role', function () {
    $requester = userWithRole('seller');
    $this->seed(ApprovalRulesSeeder::class);
    $escalator = userWithRole('owner');
    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->create([
        'created_at' => now()->subHours(10),
    ]);

    $count = $this->approvals->escalateOverdue();

    expect($count)->toBeGreaterThanOrEqual(1)
        ->and($request->fresh()->status)->toBe(ApprovalStatus::Escalated)
        ->and(DatabaseNotification::query()->where('notifiable_id', $escalator->id)->exists())->toBeTrue();
});
