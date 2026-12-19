<?php

namespace App\Events;

use App\Models\PutawayTask;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Stock was put away into a sellable bin and is now Available. Phase 09 listens and reserves backordered sales
 * lines for this product and quantity, and sends the Seller a backorder-available alert.
 */
class PutawayCompleted
{
    use Dispatchable, SerializesModels;

    public function __construct(public PutawayTask $putawayTask) {}
}
