<?php

namespace App\Services\Approvals;

use App\Enums\ApprovalStatus;
use App\Models\ApprovalRequest;
use Illuminate\Database\Eloquent\Builder;

/**
 * Everything one approver may decide, resolved once with a fixed number of queries.
 *
 * Checking any number of requests against it is pure PHP (allows) or a single SQL condition (applyTo),
 * so list pages never run per-row approval queries.
 */
final readonly class ApproverDecisionScope
{
    /**
     * @param  list<ApprovalGrant>  $grants
     * @param  list<string>  $escalationRuleKeys  Rules whose escalated requests this approver's role receives.
     */
    public function __construct(
        public int $approverId,
        public array $grants,
        public array $escalationRuleKeys,
    ) {}

    public function allows(ApprovalRequest $request): bool
    {
        $requesterId = (int) $request->requested_by;

        if ($requesterId === $this->approverId || ! $request->status->isAwaitingDecision()) {
            return false;
        }

        $ruleKey = $request->rule_key->value;

        if ($request->status === ApprovalStatus::Escalated && in_array($ruleKey, $this->escalationRuleKeys, true)) {
            return true;
        }

        $percent = $request->requested_percent === null ? null : (float) $request->requested_percent;

        foreach ($this->grants as $grant) {
            if ($grant->allows($ruleKey, $requesterId, $request->requested_value_cents, $percent)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Restricts the query to requests this approver may decide now, mirroring allows().
     *
     * @param  Builder<ApprovalRequest>  $query
     * @return Builder<ApprovalRequest>
     */
    public function applyTo(Builder $query): Builder
    {
        $query->pending()->whereNot('requested_by', $this->approverId);

        if ($this->grants === [] && $this->escalationRuleKeys === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $decidable): void {
            foreach ($this->grants as $grant) {
                $decidable->orWhere(function (Builder $rule) use ($grant): void {
                    $rule->where('rule_key', $grant->ruleKey);

                    if ($grant->excludedRequesterId !== null) {
                        $rule->whereNot('requested_by', $grant->excludedRequesterId);
                    }

                    if ($grant->limit?->maxValueCents !== null) {
                        $rule->where(fn (Builder $value) => $value->whereNull('requested_value_cents')
                            ->orWhere('requested_value_cents', '<=', $grant->limit->maxValueCents));
                    }

                    if ($grant->limit?->maxPercent !== null) {
                        $rule->where(fn (Builder $percent) => $percent->whereNull('requested_percent')
                            ->orWhere('requested_percent', '<=', $grant->limit->maxPercent));
                    }
                });
            }

            if ($this->escalationRuleKeys !== []) {
                $decidable->orWhere(fn (Builder $escalated) => $escalated
                    ->where('status', ApprovalStatus::Escalated->value)
                    ->whereIn('rule_key', $this->escalationRuleKeys));
            }
        });
    }
}
