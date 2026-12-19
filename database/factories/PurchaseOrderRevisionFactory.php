<?php

namespace Database\Factories;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrderRevision>
 */
class PurchaseOrderRevisionFactory extends Factory
{
    /**
     * @var class-string<PurchaseOrderRevision>
     */
    protected $model = PurchaseOrderRevision::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'revision' => 0,
            'snapshot' => ['header' => [], 'lines' => [], 'charges' => []],
            'reason' => 'Quantity changed by the vendor',
        ];
    }
}
