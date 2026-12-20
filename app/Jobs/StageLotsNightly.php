<?php

namespace App\Jobs;

use App\Services\Expiry\LotStagingService;
use App\Support\Scheduling\SystemActor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Nightly (01:00): restages every dated lot, moves expired stock to EXP and raises the expiry alerts. Idempotent.
 */
class StageLotsNightly implements ShouldQueue
{
    use Queueable;

    public function handle(LotStagingService $staging): void
    {
        $counts = $staging->stageNightly(SystemActor::user());

        Log::info('Lot staging finished', $counts);
    }
}
