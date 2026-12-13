<?php

namespace App\Models;

use App\Enums\ApprovalChannel;
use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Services\Approvals\ApproverResolver;
use Database\Factories\ApprovalRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'approvable_type',
    'approvable_id',
    'rule_key',
    'status',
    'channel',
    'requested_by',
    'requested_value_cents',
    'requested_percent',
    'context',
    'decided_by',
    'decided_at',
    'decision_reason',
    'escalated_at',
])]
class ApprovalRequest extends Model
{
    /** @use HasFactory<ApprovalRequestFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return MorphTo<Model, $this>
     */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @param  Builder<ApprovalRequest>  $query
     * @return Builder<ApprovalRequest>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(
            fn (ApprovalStatus $status): string => $status->value,
            ApprovalStatus::awaitingDecision(),
        ));
    }

    /**
     * Requests this user could decide right now: own permissions and limits, active delegations and escalations.
     * Same rules as ApproverResolver::canDecide(), expressed as one SQL condition.
     *
     * @param  Builder<ApprovalRequest>  $query
     * @return Builder<ApprovalRequest>
     */
    public function scopeForApprover(Builder $query, User $user): Builder
    {
        return app(ApproverResolver::class)->decisionScopeFor($user)->applyTo($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ApprovalStatus::class,
            'rule_key' => ApprovalRuleKey::class,
            'channel' => ApprovalChannel::class,
            'requested_value_cents' => 'integer',
            'requested_percent' => 'decimal:4',
            'context' => 'array',
            'decided_at' => 'datetime',
            'escalated_at' => 'datetime',
        ];
    }
}
