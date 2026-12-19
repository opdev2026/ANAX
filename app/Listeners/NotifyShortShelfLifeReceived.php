<?php

namespace App\Listeners;

use App\Events\ShortShelfLifeReceived;
use App\Services\Alerts\ManagerAlertService;

class NotifyShortShelfLifeReceived
{
    public function handle(ShortShelfLifeReceived $event): void
    {
        $lot = $event->receiptLineLot;

        app(ManagerAlertService::class)->notifyRoles(
            ['manager'],
            'Short shelf life received',
            'Lot '.($lot->lot_number ?? 'internal').' expires '.$lot->expires_on?->toDateString().' and is in quarantine awaiting a decision.',
        );
    }
}
