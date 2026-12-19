<?php

namespace App\Events;

use App\Models\TransferLine;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Goods went out but fewer arrived. Alert to the Manager; the Manager decides whether to write the shortfall off.
 */
class TransferVarianceRecorded
{
    use Dispatchable, SerializesModels;

    public function __construct(public TransferLine $line) {}
}
