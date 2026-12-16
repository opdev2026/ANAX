<?php

namespace Database\Factories;

use App\Enums\AddressType;
use App\Models\Customer;
use App\Models\CustomerAddress;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerAddress>
 */
class CustomerAddressFactory extends Factory
{
    /**
     * @var class-string<CustomerAddress>
     */
    protected $model = CustomerAddress::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'type' => AddressType::Shipping,
            'label' => 'Store',
            'line1' => fake()->streetAddress(),
            'line2' => null,
            'city' => fake()->city(),
            'state' => 'CA',
            'zip' => fake()->postcode(),
            'country' => 'US',
            'is_default' => false,
        ];
    }

    public function billing(): static
    {
        return $this->state(fn (): array => ['type' => AddressType::Billing, 'label' => 'Billing']);
    }

    public function default(): static
    {
        return $this->state(fn (): array => ['is_default' => true]);
    }
}
