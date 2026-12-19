<?php

namespace App\Events;

use App\Models\StockCount;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired after a count posts its CountAdjustment movements. Phase 13 posts the journal from this: Dr/Cr Inventory against
 * Inventory variance (shrinkage) for the net value, referencing the count, using each line's reason GL code.
 */
class StockCountPosted
{
    use Dispatchable, SerializesModels;

    /**
     * @param  list<array{reason_code_id: int|null, gl_account_code: string|null, value_cents: int, qty: float}>  $postings
     */
    public function __construct(
        public StockCount $stockCount,
        public array $postings,
    ) {}

    /**
     * Net variance value at cost, in cents.
     */
    public function netValueCents(): int
    {
        return array_sum(array_column($this->postings, 'value_cents'));
    }
}
