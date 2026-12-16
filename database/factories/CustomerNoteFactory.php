<?php

namespace Database\Factories;

use App\Enums\CustomerNoteType;
use App\Models\Customer;
use App\Models\CustomerNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerNote>
 */
class CustomerNoteFactory extends Factory
{
    /**
     * @var class-string<CustomerNote>
     */
    protected $model = CustomerNote::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'user_id' => User::factory(),
            'type' => CustomerNoteType::Note,
            'body' => fake()->sentence(),
            'follow_up_on' => null,
        ];
    }

    public function call(): static
    {
        return $this->state(fn (): array => ['type' => CustomerNoteType::Call]);
    }
}
