<?php

namespace App\Services\Approvals;

/**
 * One way an approver may decide requests of a rule: their own approve permission, or one borrowed from a delegator.
 */
final readonly class ApprovalGrant
{
    /**
     * @param  int|null  $excludedRequesterId  A delegated grant cannot decide the delegator's own requests.
     */
    public function __construct(
        public string $ruleKey,
        public ?ApprovalLimit $limit,
        public ?int $excludedRequesterId = null,
    ) {}

    public function allows(string $ruleKey, int $requesterId, ?int $valueCents, ?float $percent): bool
    {
        return $ruleKey === $this->ruleKey
            && $requesterId !== $this->excludedRequesterId
            && ($this->limit?->covers($valueCents, $percent) ?? true);
    }
}
