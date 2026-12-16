<?php

namespace Database\Factories;

use App\Enums\PaymentTermType;
use App\Models\PaymentTerm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentTerm>
 */
class PaymentTermFactory extends Factory
{
    /**
     * @var class-string<PaymentTerm>
     */
    protected $model = PaymentTerm::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'TERM'.fake()->unique()->numerify('####'),
            'name' => 'Test terms',
            'type' => PaymentTermType::Net,
            'net_days' => 30,
            'discount_percent' => null,
            'discount_days' => null,
            'is_active' => true,
        ];
    }

    public function cod(): static
    {
        return $this->state(fn (): array => ['code' => 'COD', 'name' => 'Cash on delivery', 'type' => PaymentTermType::Cod, 'net_days' => 0]);
    }

    public function net30(): static
    {
        return $this->state(fn (): array => ['code' => 'NET30', 'name' => 'Net 30', 'type' => PaymentTermType::Net, 'net_days' => 30]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
