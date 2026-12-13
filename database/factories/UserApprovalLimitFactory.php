<?php

namespace Database\Factories;

use App\Enums\ApprovalRuleKey;
use App\Models\User;
use App\Models\UserApprovalLimit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserApprovalLimit>
 */
class UserApprovalLimitFactory extends Factory
{
    /**
     * @var class-string<UserApprovalLimit>
     */
    protected $model = UserApprovalLimit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'rule_key' => ApprovalRuleKey::DiscountOverLimit,
            'max_value_cents' => null,
            'max_percent' => 10,
        ];
    }

    public function forRule(ApprovalRuleKey $rule): static
    {
        return $this->state(fn (): array => ['rule_key' => $rule]);
    }

    public function valueLimit(int $cents): static
    {
        return $this->state(fn (): array => [
            'rule_key' => ApprovalRuleKey::PurchaseOrderOverValue,
            'max_value_cents' => $cents,
            'max_percent' => null,
        ]);
    }

    public function unlimited(): static
    {
        return $this->state(fn (): array => [
            'max_value_cents' => null,
            'max_percent' => null,
        ]);
    }
}
