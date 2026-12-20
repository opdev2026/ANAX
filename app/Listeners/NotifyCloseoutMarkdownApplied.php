<?php

namespace App\Listeners;

use App\Events\CloseoutMarkdownApplied;
use App\Services\Alerts\ManagerAlertService;

/**
 * Auto-discovered from app/Listeners. Tells managers and sellers a closeout price now applies to a lot.
 */
class NotifyCloseoutMarkdownApplied
{
    public function handle(CloseoutMarkdownApplied $event): void
    {
        app(ManagerAlertService::class)->notifyRoles(
            ['manager', 'seller'],
            'Closeout markdown applied',
            'Lot '.$event->lot->lot_number.' now sells at '.number_format(((int) $event->markdown->new_price_cents) / 100, 2).' per unit as sold as is.',
        );
    }
}
