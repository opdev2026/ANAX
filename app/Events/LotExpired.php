<?php

namespace App\Events;

use App\Models\Lot;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A lot reached its expiry date and was staged Expired. Fired once, on the change.
 */
class LotExpired
{
    use Dispatchable, SerializesModels;

    public function __construct(public Lot $lot) {}
}
