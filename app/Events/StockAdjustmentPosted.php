<?php

namespace App\Events;

use App\Models\StockAdjustment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired after an approved adjustment posts. Phase 13 posts the journal: the reason code's GL account against Inventory,
 * for each line's value at cost.
 */
class StockAdjustmentPosted
{
    use Dispatchable, SerializesModels;

    /**
     * @param  list<array{reason_code_id: int|null, gl_account_code: string|null, value_cents: int, qty: float}>  $postings
     */
    public function __construct(
        public StockAdjustment $adjustment,
        public array $postings,
    ) {}
}
