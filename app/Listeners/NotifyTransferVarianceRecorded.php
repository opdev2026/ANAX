<?php

namespace App\Listeners;

use App\Events\TransferVarianceRecorded;
use App\Models\User;
use Filament\Notifications\Notification;

/**
 * Alert to the Manager: fewer goods arrived on a transfer than were sent.
 */
class NotifyTransferVarianceRecorded
{
    public function handle(TransferVarianceRecorded $event): void
    {
        $line = $event->line->loadMissing(['transfer', 'product']);

        User::query()
            ->active()
            ->permission('approve_stock_adjustment')
            ->get()
            ->each(fn (User $recipient) => Notification::make()
                ->title('Transfer shortfall')
                ->body("{$line->product->sku} on transfer {$line->transfer->number}: {$line->variance_qty} did not arrive.")
                ->warning()
                ->sendToDatabase($recipient));
    }
}
