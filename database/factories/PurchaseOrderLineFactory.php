<?php

namespace Database\Factories;

use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Lines need a product and a unit of that product: use forProductUnit() with a unit from a product that has units.
 *
 * @extends Factory<PurchaseOrderLine>
 */
class PurchaseOrderLineFactory extends Factory
{
    /**
     * @var class-string<PurchaseOrderLine>
     */
    protected $model = PurchaseOrderLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'line_no' => 1,
            'uom_qty' => 10,
            'qty_base' => 240,
            'unit_cost_cents' => 1200,
            'line_total_cents' => 12000,
            'qty_received_base' => 0,
            'qty_billed_base' => 0,
            'qty_cancelled_base' => 0,
        ];
    }

    public function forProductUnit(ProductUnit $unit, float $uomQty = 10, int $unitCostCents = 1200): static
    {
        return $this->state(fn (): array => [
            'product_id' => $unit->product_id,
            'product_unit_id' => $unit->getKey(),
            'uom_qty' => $uomQty,
            'qty_base' => round($uomQty * (float) $unit->factor, 4),
            'unit_cost_cents' => $unitCostCents,
            'line_total_cents' => (int) round($uomQty * $unitCostCents),
        ]);
    }
}
