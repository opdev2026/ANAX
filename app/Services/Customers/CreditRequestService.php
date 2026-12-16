<?php

namespace App\Services\Customers;

use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Enums\CreditRequestStatus;
use App\Models\ApprovalRequest;
use App\Models\CreditRequest;
use App\Models\Customer;
use App\Models\PaymentTerm;
use App\Models\User;
use App\Services\Approvals\ApprovalService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Credit requests (Workflow 11). A seller asks for a limit and terms; only the owner can grant them, through the
 * approvals engine. The customer stays COD until a grant is approved.
 */
class CreditRequestService
{
    /**
     * @param  array<string, mixed>|null  $tradeReferences
     *
     * @throws AuthorizationException
     * @throws CustomerException
     */
    public function submit(
        User $requester,
        Customer $customer,
        int $requestedLimitCents,
        PaymentTerm $requestedPaymentTerm,
        ?string $justification = null,
        ?array $tradeReferences = null,
    ): CreditRequest {
        Gate::forUser($requester)->authorize('create_credit_request');
        Gate::forUser($requester)->authorize('view', $customer);

        if ($customer->creditRequests()->pending()->exists()) {
            throw CustomerException::creditRequestAlreadyPending();
        }

        return DB::transaction(function () use ($requester, $customer, $requestedLimitCents, $requestedPaymentTerm, $justification, $tradeReferences): CreditRequest {
            $creditRequest = CreditRequest::query()->create([
                'customer_id' => $customer->getKey(),
                'requested_by' => $requester->getKey(),
                'requested_limit_cents' => $requestedLimitCents,
                'requested_payment_term_id' => $requestedPaymentTerm->getKey(),
                'justification' => $justification,
                'trade_references' => $tradeReferences,
                'status' => CreditRequestStatus::Pending,
            ]);

            app(ApprovalService::class)->request(
                $creditRequest,
                ApprovalRuleKey::CreditTermsGrant,
                $requester,
                $requestedLimitCents,
                null,
                ['customer_id' => $customer->getKey()],
            );

            return $creditRequest;
        });
    }

    /**
     * Approves the request, optionally with a different limit or terms. The approvals engine checks the approver
     * (owner only); its decision then applies the grant to the customer.
     *
     * @throws AuthorizationException
     * @throws CustomerException
     */
    public function approve(
        User $approver,
        CreditRequest $creditRequest,
        ?int $approvedLimitCents = null,
        ?PaymentTerm $approvedPaymentTerm = null,
    ): CreditRequest {
        Gate::forUser($approver)->authorize('approve_credit_terms_grant');

        return DB::transaction(function () use ($approver, $creditRequest, $approvedLimitCents, $approvedPaymentTerm): CreditRequest {
            $pending = $this->pendingApproval($creditRequest);

            $creditRequest->forceFill([
                'approved_limit_cents' => $approvedLimitCents ?? $creditRequest->requested_limit_cents,
                'approved_payment_term_id' => $approvedPaymentTerm?->getKey() ?? $creditRequest->requested_payment_term_id,
            ])->save();

            app(ApprovalService::class)->approve($pending, $approver);

            return $creditRequest->refresh();
        });
    }

    /**
     * @throws AuthorizationException
     * @throws CustomerException
     */
    public function reject(User $approver, CreditRequest $creditRequest, string $reason): CreditRequest
    {
        Gate::forUser($approver)->authorize('approve_credit_terms_grant');

        $pending = $this->pendingApproval($creditRequest);

        app(ApprovalService::class)->reject($pending, $approver, $reason);

        return $creditRequest->refresh();
    }

    /**
     * Applies an approval decision to the request and, when approved, to the customer. Called by
     * ApplyCreditRequestDecision inside the approval transaction.
     */
    public function applyDecision(CreditRequest $creditRequest, ApprovalRequest $decision): void
    {
        $approved = $decision->status === ApprovalStatus::Approved;

        $creditRequest->forceFill([
            'status' => $approved ? CreditRequestStatus::Approved : CreditRequestStatus::Rejected,
            'decided_by' => $decision->decided_by,
            'decided_at' => $decision->decided_at,
            'decision_reason' => $decision->decision_reason,
        ])->save();

        if (! $approved) {
            return;
        }

        Customer::query()->whereKey($creditRequest->customer_id)->firstOrFail()->forceFill([
            'credit_limit_cents' => $creditRequest->approved_limit_cents ?? $creditRequest->requested_limit_cents,
            'payment_term_id' => $creditRequest->approved_payment_term_id ?? $creditRequest->requested_payment_term_id,
        ])->save();
    }

    /**
     * @throws CustomerException
     */
    private function pendingApproval(CreditRequest $creditRequest): ApprovalRequest
    {
        if ($creditRequest->status !== CreditRequestStatus::Pending) {
            throw CustomerException::creditRequestNotPending();
        }

        $pending = $creditRequest->pendingApproval();

        if ($pending === null) {
            throw CustomerException::creditRequestNotPending();
        }

        return $pending;
    }
}
