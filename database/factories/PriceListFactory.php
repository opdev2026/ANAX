<?php

namespace Database\Factories;

use App\Enums\PriceListType;
use App\Models\PriceList;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceList>
 */
class PriceListFactory extends Factory
{
    /**
     * @var class-string<PriceList>
     */
    protected $model = PriceList::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true).' list',
            'type' => PriceListType::Wholesale,
            'customer_id' => null,
            'parent_price_list_id' => null,
            'is_tax_inclusive' => false,
            'is_active' => true,
        ];
    }

    public function wholesale(): static
    {
        return $this->state(fn (): array => ['type' => PriceListType::Wholesale, 'name' => 'Wholesale']);
    }

    public function retail(): static
    {
        return $this->state(fn (): array => ['type' => PriceListType::Retail, 'name' => 'Retail']);
    }

    public function online(): static
    {
        return $this->state(fn (): array => ['type' => PriceListType::Online, 'name' => 'Online']);
    }

    public function forCustomer(int $customerId): static
    {
        return $this->state(fn (): array => [
            'type' => PriceListType::Customer,
            'customer_id' => $customerId,
            'name' => 'Customer #'.$customerId,
        ]);
    }

    public function withParent(PriceList $parent): static
    {
        return $this->state(fn (): array => ['parent_price_list_id' => $parent->getKey()]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
