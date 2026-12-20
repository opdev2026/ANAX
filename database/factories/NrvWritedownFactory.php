<?php

namespace Database\Factories;

use App\Enums\WriteDownState;
use App\Models\Lot;
use App\Models\NrvWritedown;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NrvWritedown>
 */
class NrvWritedownFactory extends Factory
{
    /**
     * @var class-string<NrvWritedown>
     */
    protected $model = NrvWritedown::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lot_id' => Lot::factory(),
            'qty_base' => 10,
            'unit_cost_cents' => 500,
            'nrv_per_unit_cents' => 300,
            'writedown_cents' => 2000,
            'state' => WriteDownState::Proposed,
            'proposed_at' => now(),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['state' => WriteDownState::Approved, 'approved_at' => now()]);
    }
}
