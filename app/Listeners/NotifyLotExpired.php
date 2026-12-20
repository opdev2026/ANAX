<?php

namespace App\Listeners;

use App\Events\LotExpired;
use App\Services\Alerts\ManagerAlertService;

/**
 * Auto-discovered from app/Listeners. Tells managers and inventory that a lot has expired.
 */
class NotifyLotExpired
{
    public function handle(LotExpired $event): void
    {
        app(ManagerAlertService::class)->notifyRoles(
            ['manager', 'inventory'],
            'Lot expired',
            'Lot '.$event->lot->lot_number.' has expired. Its stock has been moved to the EXP location.',
        );
    }
}
