<?php

namespace App\Listeners;

use App\Events\ReceivingDiscrepancyFound;
use App\Services\Alerts\ManagerAlertService;

class NotifyReceivingDiscrepancy
{
    public function handle(ReceivingDiscrepancyFound $event): void
    {
        app(ManagerAlertService::class)->notifyRoles(
            ['manager', 'accountant'],
            'Receiving discrepancy',
            "Receipt {$event->receipt->number}: ".implode('; ', $event->discrepancies).'.',
        );
    }
}
