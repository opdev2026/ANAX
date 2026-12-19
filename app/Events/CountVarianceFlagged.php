<?php

namespace App\Events;

use App\Models\StockCountLine;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A counted line is outside tolerance and needs a recount by someone else (alert to Manager and Owner).
 */
class CountVarianceFlagged
{
    use Dispatchable, SerializesModels;

    public function __construct(public StockCountLine $line) {}
}
