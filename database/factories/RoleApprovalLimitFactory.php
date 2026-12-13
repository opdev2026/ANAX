<?php

namespace Database\Factories;

use App\Enums\ApprovalRuleKey;
use App\Models\Role;
use App\Models\RoleApprovalLimit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoleApprovalLimit>
 */
class RoleApprovalLimitFactory extends Factory
{
    /**
     * @var class-string<RoleApprovalLimit>
     */
    protected $model = RoleApprovalLimit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'role_id' => Role::factory(),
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
}
