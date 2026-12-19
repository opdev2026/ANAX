<?php

namespace Database\Factories;

use App\Enums\LotStage;
use App\Models\Lot;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lot>
 */
class LotFactory extends Factory
{
    /**
     * @var class-string<Lot>
     */
    protected $model = Lot::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'product_variant_id' => null,
            'lot_number' => 'LOT-'.fake()->unique()->numerify('######'),
            'is_internal' => false,
            'expires_on' => null,
            'manufactured_on' => null,
            'stage' => LotStage::Available,
            'stage_changed_at' => now(),
            'received_at' => now()->subDays(fake()->numberBetween(1, 30)),
            'unit_cost_cents' => 500,
            'is_sold_as_is' => false,
            'is_on_hold' => false,
        ];
    }

    public function expiringIn(int $days): static
    {
        return $this->state(fn (): array => ['expires_on' => now()->addDays($days)->toDateString()]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'expires_on' => now()->subDays(5)->toDateString(),
            'stage' => LotStage::Expired,
        ]);
    }

    public function onHold(string $reason = 'Recall check'): static
    {
        return $this->state(fn (): array => ['is_on_hold' => true, 'hold_reason' => $reason]);
    }

    public function inStage(LotStage $stage): static
    {
        return $this->state(fn (): array => ['stage' => $stage]);
    }

    public function receivedAt(\DateTimeInterface $receivedAt): static
    {
        return $this->state(fn (): array => ['received_at' => $receivedAt]);
    }

    public function internal(): static
    {
        return $this->state(fn (): array => ['is_internal' => true]);
    }
}
