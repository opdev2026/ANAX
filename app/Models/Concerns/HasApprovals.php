<?php

namespace App\Models\Concerns;

use App\Models\ApprovalRequest;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasApprovals
{
    /**
     * @return MorphMany<ApprovalRequest, $this>
     */
    public function approvalRequests(): MorphMany
    {
        return $this->morphMany(ApprovalRequest::class, 'approvable')->latest('id');
    }

    public function pendingApproval(): ?ApprovalRequest
    {
        return $this->approvalRequests()->pending()->first();
    }

    public function isAwaitingApproval(): bool
    {
        return $this->approvalRequests()->pending()->exists();
    }
}
