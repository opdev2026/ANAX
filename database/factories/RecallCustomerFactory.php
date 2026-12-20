<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Lot;
use App\Models\Recall;
use App\Models\RecallCustomer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecallCustomer>
 */
class RecallCustomerFactory extends Factory
{
    /**
     * @var class-string<RecallCustomer>
     */
    protected $model = RecallCustomer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'recall_id' => Recall::factory(),
            'customer_id' => Customer::factory(),
            'lot_id' => Lot::factory(),
            'document_label' => 'SO-'.fake()->unique()->numerify('######'),
            'qty_base' => 5,
            'shipped_at' => now()->subDays(3),
            'notified_at' => null,
        ];
    }
}
