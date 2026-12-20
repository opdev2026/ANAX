<?php

namespace App\Services\Approvals;

use App\Enums\ApprovalChannel;
use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Events\ApprovalDecided;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRule;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Creates, decides and escalates approval requests. Each decision re-checks eligibility inside a transaction.
 */
class ApprovalService
{
    public function __construct(private ApproverResolver $resolver) {}

    /**
     * Opens a request on a subject and notifies every eligible approver.
     *
     * @param  User|null  $requester  Null when the system raises the request (a nightly proposal); nobody is then excluded as requester.
     * @param  array<string, mixed>  $context  Snapshot of prices, limits and check results.
     */
    public function request(
        Model $subject,
        ApprovalRuleKey $rule,
        ?User $requester,
        ?int $valueCents,
        ?float $percent,
        array $context = [],
    ): ApprovalRequest {
        $approvalRequest = DB::transaction(fn (): ApprovalRequest => ApprovalRequest::query()->create([
            'approvable_type' => $subject->getMorphClass(),
            'approvable_id' => $subject->getKey(),
            'rule_key' => $rule,
            'status' => ApprovalStatus::Pending,
            'channel' => ApprovalChannel::Notification,
            'requested_by' => $requester?->id,
            'requested_value_cents' => $valueCents,
            'requested_percent' => $percent,
            'context' => $context,
        ]));

        // No user has id 0, so a system request excludes nobody.
        $approvers = $this->resolver->resolve($rule, $valueCents, $percent, $requester?->id ?? 0);

        foreach ($approvers as $approver) {
            $this->notify(
                $approver,
                'Approval needed',
                $rule->getLabel().' requested by '.($requester?->name ?? 'the system').'.',
                $approvalRequest,
            );
        }

        return $approvalRequest;
    }

    /**
     * @throws ApprovalException
     */
    public function approve(ApprovalRequest $approvalRequest, User $approver): ApprovalRequest
    {
        return $this->decide($approvalRequest, $approver, ApprovalStatus::Approved, ApprovalChannel::Notification, null);
    }

    /**
     * @throws ApprovalException when the reason is blank or the approver is not eligible
     */
    public function reject(ApprovalRequest $approvalRequest, User $approver, string $reason): ApprovalRequest
    {
        if (trim($reason) === '') {
            throw ApprovalException::reasonRequired();
        }

        return $this->decide($approvalRequest, $approver, ApprovalStatus::Rejected, ApprovalChannel::Notification, trim($reason));
    }

    /**
     * Register-side instant approval: the approver's PIN must match, then the usual eligibility applies.
     *
     * @throws ApprovalException
     */
    public function approveWithPin(ApprovalRequest $approvalRequest, User $approver, string $pin): ApprovalRequest
    {
        if (! $approver->verifyPin($pin)) {
            throw ApprovalException::invalidPin();
        }

        return $this->decide($approvalRequest, $approver, ApprovalStatus::Approved, ApprovalChannel::Pin, null);
    }

    /**
     * Moves pending requests older than their rule's escalation window to Escalated and notifies the escalation role.
     *
     * @return int Number of requests escalated.
     */
    public function escalateOverdue(): int
    {
        $escalated = 0;

        ApprovalRule::query()
            ->active()
            ->whereNotNull('escalate_after_minutes')
            ->get()
            ->each(function (ApprovalRule $rule) use (&$escalated): void {
                $overdue = ApprovalRequest::query()
                    ->where('status', ApprovalStatus::Pending->value)
                    ->where('rule_key', $rule->key->value)
                    ->where('created_at', '<=', now()->subMinutes($rule->escalate_after_minutes))
                    ->get();

                if ($overdue->isEmpty()) {
                    return;
                }

                ApprovalRequest::query()
                    ->whereKey($overdue->modelKeys())
                    ->update([
                        'status' => ApprovalStatus::Escalated->value,
                        'escalated_at' => now(),
                        'updated_at' => now(),
                    ]);

                $recipients = User::query()->active()->withRole($rule->escalate_to_role)->get();

                foreach ($overdue as $approvalRequest) {
                    foreach ($recipients as $recipient) {
                        $this->notify($recipient, 'Approval escalated', "{$rule->name} waited past its deadline.", $approvalRequest);
                    }
                }

                $escalated += $overdue->count();
            });

        return $escalated;
    }

    /**
     * @throws ApprovalException
     */
    private function decide(
        ApprovalRequest $approvalRequest,
        User $approver,
        ApprovalStatus $status,
        ApprovalChannel $channel,
        ?string $reason,
    ): ApprovalRequest {
        return DB::transaction(function () use ($approvalRequest, $approver, $status, $channel, $reason): ApprovalRequest {
            $locked = ApprovalRequest::query()->whereKey($approvalRequest->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->status->isAwaitingDecision()) {
                throw ApprovalException::notAwaitingDecision();
            }

            if ((int) $locked->requested_by === $approver->id) {
                throw ApprovalException::selfApprovalNotAllowed();
            }

            if (! $this->resolver->canDecide($locked, $approver)) {
                throw ApprovalException::notEligible();
            }

            $locked->forceFill([
                'status' => $status,
                'channel' => $channel,
                'decided_by' => $approver->id,
                'decided_at' => now(),
                'decision_reason' => $reason,
            ])->save();

            event(new ApprovalDecided($locked));

            return $locked;
        });
    }

    private function notify(User $recipient, string $title, string $body, ApprovalRequest $approvalRequest): void
    {
        Notification::make()
            ->title($title)
            ->body($body)
            ->actions([
                Action::make('open')
                    ->label('Open')
                    ->url(ApprovalRequestResource::getUrl('view', ['record' => $approvalRequest], panel: 'admin')),
            ])
            ->sendToDatabase($recipient);
    }
}
