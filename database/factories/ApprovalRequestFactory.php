<?php

namespace Database\Factories;

use App\Enums\ApprovalChannel;
use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<ApprovalRequest>
 */
class ApprovalRequestFactory extends Factory
{
    /**
     * @var class-string<ApprovalRequest>
     */
    protected $model = ApprovalRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'approvable_type' => User::class,
            'approvable_id' => fn (): int => User::factory()->create()->getKey(),
            'rule_key' => ApprovalRuleKey::DiscountOverLimit,
            'status' => ApprovalStatus::Pending,
            'channel' => ApprovalChannel::Notification,
            'requested_by' => User::factory(),
            'requested_value_cents' => null,
            'requested_percent' => 15,
            'context' => ['note' => 'factory'],
        ];
    }

    public function forSubject(Model $subject): static
    {
        return $this->state(fn (): array => [
            'approvable_type' => $subject->getMorphClass(),
            'approvable_id' => $subject->getKey(),
        ]);
    }

    public function forRule(ApprovalRuleKey $rule): static
    {
        return $this->state(fn (): array => ['rule_key' => $rule]);
    }

    public function valueOf(int $cents): static
    {
        return $this->state(fn (): array => [
            'rule_key' => ApprovalRuleKey::PurchaseOrderOverValue,
            'requested_value_cents' => $cents,
            'requested_percent' => null,
        ]);
    }

    public function requestedBy(User $user): static
    {
        return $this->state(fn (): array => ['requested_by' => $user->getKey()]);
    }

    public function escalated(): static
    {
        return $this->state(fn (): array => [
            'status' => ApprovalStatus::Escalated,
            'escalated_at' => now(),
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn (): array => [
            'status' => ApprovalStatus::Approved,
            'decided_at' => now(),
        ]);
    }
}
