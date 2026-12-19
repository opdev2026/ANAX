<?php

namespace App\Events;

use App\Models\Receipt;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A confirmed receipt has a short, over, damaged or unplanned line. Alerts the Manager and the Accountant.
 */
class ReceivingDiscrepancyFound
{
    use Dispatchable, SerializesModels;

    /**
     * @param  list<string>  $discrepancies
     */
    public function __construct(
        public Receipt $receipt,
        public array $discrepancies,
    ) {}
}
