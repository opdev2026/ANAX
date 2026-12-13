<?php

namespace Database\Factories;

use App\Enums\ApprovalRuleKey;
use App\Models\ApprovalRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApprovalRule>
 */
class ApprovalRuleFactory extends Factory
{
    /**
     * @var class-string<ApprovalRule>
     */
    protected $model = ApprovalRule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $key = fake()->randomElement(ApprovalRuleKey::cases());

        return [
            'key' => $key,
            'name' => $key->getLabel(),
            'escalate_after_minutes' => 60,
            'escalate_to_role' => 'owner',
            'is_active' => true,
        ];
    }

    public function forRule(ApprovalRuleKey $rule, ?int $escalateAfterMinutes = 60): static
    {
        return $this->state(fn (): array => [
            'key' => $rule,
            'name' => $rule->getLabel(),
            'escalate_after_minutes' => $escalateAfterMinutes,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
