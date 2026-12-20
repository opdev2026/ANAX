<?php

namespace Database\Factories;

use App\Enums\RecallState;
use App\Models\Recall;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Recall>
 */
class RecallFactory extends Factory
{
    /**
     * @var class-string<Recall>
     */
    protected $model = Recall::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reason' => 'Foreign material reported by the vendor',
            'state' => RecallState::Open,
            'opened_by' => User::factory(),
        ];
    }

    public function onHold(): static
    {
        return $this->state(fn (): array => ['state' => RecallState::OnHold]);
    }

    public function closed(): static
    {
        return $this->state(fn (): array => ['state' => RecallState::Closed, 'closed_at' => now()]);
    }
}
