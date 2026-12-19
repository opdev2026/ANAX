<?php

namespace App\Events;

use App\Models\StockMovement;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after every ledger row is written, inside the same transaction. Listeners refresh read models; later phases
 * add the posting engine, backorder release and alerts here.
 */
class StockMoved
{
    use Dispatchable;

    public function __construct(public StockMovement $movement) {}
}
