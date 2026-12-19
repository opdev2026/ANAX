<?php

namespace App\Services\InventoryControl;

use App\Enums\AbcClass;
use App\Enums\MovementType;
use App\Models\ProductAbcClass;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/**
 * Pareto classes per product and warehouse on twelve months of cost of goods issued: the products making up the first
 * 80% of value are A, the next 15% B, the rest C.
 */
class AbcClassService
{
    private const float A_SHARE = 0.80;

    private const float B_SHARE = 0.95;

    /**
     * @return int Number of product-warehouse rows classified.
     */
    public function recalculate(): int
    {
        $rows = StockMovement::query()
            ->whereIn('type', [MovementType::Shipment->value, MovementType::Pick->value, MovementType::PosSale->value])
            ->where('occurred_at', '>=', now()->subYear())
            ->whereNotNull('warehouse_id')
            ->groupBy('product_id', 'warehouse_id')
            ->get(['product_id', 'warehouse_id', DB::raw('SUM(total_cost_cents) AS value_cents')]);

        $now = now();
        $classified = [];

        foreach ($rows->groupBy('warehouse_id') as $warehouseRows) {
            $sorted = $warehouseRows->sortByDesc(fn ($row): int => (int) $row->value_cents)->values();
            $total = (float) $sorted->sum(fn ($row): int => (int) $row->value_cents);
            $cumulativeBefore = 0.0;

            foreach ($sorted as $row) {
                $share = $total > 0 ? $cumulativeBefore / $total : 1.0;
                $class = match (true) {
                    $share < self::A_SHARE => AbcClass::A,
                    $share < self::B_SHARE => AbcClass::B,
                    default => AbcClass::C,
                };

                $classified[] = [
                    'product_id' => (int) $row->product_id,
                    'warehouse_id' => (int) $row->warehouse_id,
                    'abc_class' => $class->value,
                    'annual_value_cents' => (int) $row->value_cents,
                    'computed_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $cumulativeBefore += (float) $row->value_cents;
            }
        }

        if ($classified !== []) {
            ProductAbcClass::query()->upsert(
                $classified,
                ['product_id', 'warehouse_id'],
                ['abc_class', 'annual_value_cents', 'computed_at', 'updated_at'],
            );
        }

        return count($classified);
    }
}
