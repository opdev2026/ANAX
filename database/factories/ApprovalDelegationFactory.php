<?php

namespace Database\Factories;

use App\Models\ApprovalDelegation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApprovalDelegation>
 */
class ApprovalDelegationFactory extends Factory
{
    /**
     * @var class-string<ApprovalDelegation>
     */
    protected $model = ApprovalDelegation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'delegator_id' => User::factory(),
            'delegate_id' => User::factory(),
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'rule_keys' => null,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subDay(),
        ]);
    }

    public function upcoming(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(3),
        ]);
    }

    /**
     * @param  list<string>  $ruleKeys
     */
    public function forRules(array $ruleKeys): static
    {
        return $this->state(fn (): array => ['rule_keys' => $ruleKeys]);
    }
}
