<?php

namespace App\Events;

use App\Enums\LotStage;
use App\Models\Lot;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A lot moved between stages (nightly staging, manual closeout, expiry correction).
 */
class LotStageChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Lot $lot,
        public LotStage $from,
        public LotStage $to,
        public string $reason,
    ) {}
}
