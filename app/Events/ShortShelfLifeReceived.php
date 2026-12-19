<?php

namespace App\Events;

use App\Models\ReceiptLineLot;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A lot arrived with less remaining shelf life than the product allows. It sits in quarantine until a Manager decides.
 */
class ShortShelfLifeReceived
{
    use Dispatchable, SerializesModels;

    public function __construct(public ReceiptLineLot $receiptLineLot) {}
}
