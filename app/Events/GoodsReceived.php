<?php

namespace App\Events;

use App\Models\Receipt;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A receipt was confirmed. Phase 13 listens and posts Dr Inventory / Cr GRNI at the ordered cost in $valueCents plus
 * the estimated charges in $estimatedChargesCents. Phase 06 posts no journal itself.
 *
 * @phpstan-type ReceiptLineValue array{receipt_line_id: int, product_id: int, qty_base: float, unit_cost_cents: int, value_cents: int}
 */
class GoodsReceived
{
    use Dispatchable, SerializesModels;

    /**
     * @param  list<ReceiptLineValue>  $lines  Lines that reached stock (set-aside lines are left out).
     */
    public function __construct(
        public Receipt $receipt,
        public int $valueCents,
        public array $lines,
        public int $estimatedChargesCents,
    ) {}
}
