<?php

namespace Database\Factories;

use App\Enums\ReceiptLineOutcome;
use App\Models\ProductUnit;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Lines need a product unit: use forProductUnit() with a unit from a product that has units.
 *
 * @extends Factory<ReceiptLine>
 */
class ReceiptLineFactory extends Factory
{
    /**
     * @var class-string<ReceiptLine>
     */
    protected $model = ReceiptLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'receipt_id' => Receipt::factory(),
            'uom_qty' => 1,
            'qty_base' => 1,
            'qty_damaged_base' => 0,
            'unit_cost_cents' => 1200,
            'is_unplanned' => false,
            'over_receipt_base' => 0,
            'outcome' => ReceiptLineOutcome::Accepted,
        ];
    }

    public function forProductUnit(ProductUnit $unit, float $uomQty = 1, int $unitCostCents = 1200): static
    {
        return $this->state(fn (): array => [
            'product_id' => $unit->product_id,
            'product_unit_id' => $unit->getKey(),
            'uom_qty' => $uomQty,
            'qty_base' => round($uomQty * (float) $unit->factor, 4),
            'unit_cost_cents' => $unitCostCents,
        ]);
    }

    public function unplanned(): static
    {
        return $this->state(fn (): array => ['is_unplanned' => true, 'purchase_order_line_id' => null]);
    }
}
