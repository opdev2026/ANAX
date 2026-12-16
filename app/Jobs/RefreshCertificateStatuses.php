<?php

namespace App\Jobs;

use App\Services\Customers\ResaleCertificateService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Daily: expires resale permits past their end date, alerts Managers and Owners and recomputes tax exemption.
 */
class RefreshCertificateStatuses implements ShouldQueue
{
    use Queueable;

    public function handle(ResaleCertificateService $certificates): void
    {
        $certificates->refreshStatuses();
    }
}
