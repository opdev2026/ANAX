<?php

namespace App\Jobs;

use App\Services\Agreements\AgreementService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Daily: moves distribution agreements to Expiring and Expired from their dates and sends the alerts.
 */
class RefreshAgreementStatuses implements ShouldQueue
{
    use Queueable;

    public function handle(AgreementService $agreements): void
    {
        $agreements->refreshStatuses();
    }
}
