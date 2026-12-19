<?php

namespace App\Listeners;

use App\Events\CountVarianceFlagged;
use App\Models\User;
use Filament\Notifications\Notification;

/**
 * Alert to the Manager and Owner: a counted line is outside tolerance and needs a recount by someone else.
 */
class NotifyCountVarianceFlagged
{
    public function handle(CountVarianceFlagged $event): void
    {
        $line = $event->line->loadMissing(['stockCount', 'product']);

        User::query()
            ->active()
            ->permission('approve_count_variance')
            ->get()
            ->each(fn (User $recipient) => Notification::make()
                ->title('Count variance above tolerance')
                ->body("{$line->product->sku} on count {$line->stockCount->number} needs a recount by a different person.")
                ->warning()
                ->sendToDatabase($recipient));
    }
}
