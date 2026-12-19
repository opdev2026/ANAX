<?php

namespace Database\Factories;

use App\Enums\DisposalState;
use App\Enums\DisposalType;
use App\Models\Disposal;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Disposal>
 */
class DisposalFactory extends Factory
{
    /**
     * @var class-string<Disposal>
     */
    protected $model = Disposal::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => DisposalType::Disposal,
            'warehouse_id' => Warehouse::factory(),
            'state' => DisposalState::Draft,
            'total_value_cents' => 0,
            'requested_by' => User::factory(),
            'created_by' => User::factory(),
        ];
    }

    public function sample(): static
    {
        return $this->state(fn (): array => ['type' => DisposalType::Sample, 'recipient_name' => 'Sample recipient']);
    }

    public function donation(): static
    {
        return $this->state(fn (): array => ['type' => DisposalType::Donation, 'recipient_name' => 'Food bank']);
    }

    public function pendingApproval(): static
    {
        return $this->state(fn (): array => ['state' => DisposalState::PendingApproval]);
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['state' => DisposalState::Approved, 'approved_at' => now()]);
    }

    public function posted(): static
    {
        return $this->state(fn (): array => ['state' => DisposalState::Posted, 'approved_at' => now(), 'posted_at' => now()]);
    }
}
