<?php

use App\Enums\ApprovalRuleKey;
use App\Enums\UserStatus;
use App\Models\ApprovalDelegation;
use App\Models\ApprovalRequest;
use App\Models\Role;
use App\Models\RoleApprovalLimit;
use App\Models\User;
use App\Models\UserApprovalLimit;
use App\Services\Approvals\ApprovalLimit;
use App\Services\Approvals\ApproverResolver;

it('excludes the requester from the approvers', function () {
    $manager = userWithRole('manager');
    $other = userWithRole('manager');

    $approvers = app(ApproverResolver::class)->resolve(ApprovalRuleKey::PurchaseOrderOverValue, 500_000, null, $manager->id);

    expect($approvers->pluck('id')->all())->toContain($other->id)
        ->and($approvers->pluck('id')->all())->not->toContain($manager->id);
});

it('uses a user override ahead of the role limit', function () {
    $manager = userWithRole('manager');
    $approver = userWithRole('manager');

    UserApprovalLimit::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->valueLimit(100_000)->create(['user_id' => $approver->id]);

    $limit = app(ApproverResolver::class)->limitsForUsers([$approver->id], ApprovalRuleKey::PurchaseOrderOverValue)[$approver->id][ApprovalRuleKey::PurchaseOrderOverValue->value];

    expect($limit->covers(200_000, null))->toBeFalse()
        ->and($limit->covers(50_000, null))->toBeTrue();
});

it('falls back to the most permissive role limit when there is no override', function () {
    $approver = userWithRole('manager');
    $approver->assignRole('accountant');

    RoleApprovalLimit::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->valueLimit(100_000)->create(['role_id' => Role::query()->where('name', 'manager')->value('id')]);
    RoleApprovalLimit::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->valueLimit(900_000)->create(['role_id' => Role::query()->where('name', 'accountant')->value('id')]);

    $limit = app(ApproverResolver::class)->limitsForUsers([$approver->id], ApprovalRuleKey::PurchaseOrderOverValue)[$approver->id][ApprovalRuleKey::PurchaseOrderOverValue->value];

    expect($limit->covers(800_000, null))->toBeTrue();
});

it('lets an active delegate approve during the delegation window only', function () {
    $delegator = userWithRole('manager');
    $delegate = User::factory()->create();
    $requester = userWithRole('seller');

    ApprovalDelegation::factory()->create([
        'delegator_id' => $delegator->id,
        'delegate_id' => $delegate->id,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addHour(),
    ]);

    $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->create();

    expect(app(ApproverResolver::class)->canDecide($request, $delegate))->toBeTrue();

    ApprovalDelegation::query()->update(['ends_at' => now()->subMinute()]);

    expect(app(ApproverResolver::class)->canDecide($request, $delegate))->toBeFalse();
});

it('keeps the approver query count flat with many approvers', function () {
    User::factory()->count(12)->create()->each(fn (User $user) => $user->assignRole('manager'));

    $requester = userWithRole('manager');
    $resolver = app(ApproverResolver::class);

    $count = countQueries(fn () => $resolver->resolve(ApprovalRuleKey::PurchaseOrderOverValue, 500_000, null, $requester->id));

    expect($count)->toBeLessThanOrEqual(8);
});

it('reports a limit with its covers rule', function () {
    $limit = new ApprovalLimit(maxValueCents: 1_000, maxPercent: null);

    expect($limit->covers(1_000, null))->toBeTrue()
        ->and($limit->covers(1_001, null))->toBeFalse();
});

describe('decision scope', function () {
    it('lists delegated requests under the delegate, except the delegator\'s own', function () {
        $delegator = userWithRole('manager');
        $delegate = userWithRole('seller');
        $requester = userWithRole('seller');

        ApprovalDelegation::factory()->create([
            'delegator_id' => $delegator->id,
            'delegate_id' => $delegate->id,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
        ]);

        $fromRequester = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->create();
        $fromDelegator = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($delegator)->create();

        expect(ApprovalRequest::query()->forApprover($delegate)->pluck('id')->all())->toBe([$fromRequester->id])
            ->and(app(ApproverResolver::class)->canDecide($fromDelegator, $delegate))->toBeFalse();
    });

    it('limits a delegation to its rule keys', function () {
        $delegator = userWithRole('manager');
        $delegate = userWithRole('seller');
        $requester = userWithRole('seller');

        ApprovalDelegation::factory()->forRules([ApprovalRuleKey::WriteOff->value])->create([
            'delegator_id' => $delegator->id,
            'delegate_id' => $delegate->id,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
        ]);

        $writeOff = ApprovalRequest::factory()->forRule(ApprovalRuleKey::WriteOff)->requestedBy($requester)->create();
        $purchase = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->create();

        $resolver = app(ApproverResolver::class);

        expect($resolver->canDecide($writeOff, $delegate))->toBeTrue()
            ->and($resolver->canDecide($purchase, $delegate))->toBeFalse();
    });

    it('lists escalated requests under the escalation role even without the approve permission', function () {
        $owner = ownerUser();
        $accountant = userWithRole('accountant');
        $requester = userWithRole('seller');

        $escalated = ApprovalRequest::factory()->forRule(ApprovalRuleKey::WriteOff)->requestedBy($requester)->escalated()->create();

        expect(ApprovalRequest::query()->forApprover($owner)->pluck('id')->all())->toContain($escalated->id)
            ->and(app(ApproverResolver::class)->canDecide($escalated, $accountant))->toBeFalse();
    });

    it('never lets a deactivated user decide', function () {
        $manager = userWithRole('manager');
        $request = ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy(userWithRole('seller'))->create();

        $manager->forceFill(['status' => UserStatus::Deactivated])->save();

        expect(app(ApproverResolver::class)->canDecide($request, $manager))->toBeFalse()
            ->and(ApprovalRequest::query()->forApprover($manager)->count())->toBe(0);
    });

    it('agrees between the SQL filter and the per-request check', function () {
        $approver = userWithRole('manager');
        $delegate = userWithRole('seller');
        $requester = userWithRole('seller');

        UserApprovalLimit::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->valueLimit(100_000)->create(['user_id' => $approver->id]);
        ApprovalDelegation::factory()->create([
            'delegator_id' => $approver->id,
            'delegate_id' => $delegate->id,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
        ]);

        $requests = collect([
            ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(50_000)->create(),
            ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($requester)->valueOf(500_000)->create(),
            ApprovalRequest::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->requestedBy($approver)->valueOf(50_000)->create(),
            ApprovalRequest::factory()->forRule(ApprovalRuleKey::WriteOff)->requestedBy($requester)->escalated()->create(),
            ApprovalRequest::factory()->forRule(ApprovalRuleKey::RegisterVariance)->requestedBy($requester)->create(),
        ]);

        $resolver = app(ApproverResolver::class);

        foreach ([$approver, $delegate, ownerUser()] as $user) {
            $scope = $resolver->decisionScopeFor($user);

            $allowedInPhp = $requests->filter(fn (ApprovalRequest $request): bool => $scope->allows($request->fresh()))->pluck('id')->sort()->values()->all();
            $allowedInSql = $scope->applyTo(ApprovalRequest::query())->pluck('id')->sort()->values()->all();

            expect($allowedInSql)->toBe($allowedInPhp);
        }
    });
});
