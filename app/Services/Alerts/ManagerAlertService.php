<?php

namespace App\Services\Alerts;

use App\Models\User;
use Filament\Notifications\Notification;

/**
 * In-app alerts for purchasing and sales leadership (Owner and Manager roles). Phase 17 replaces this with the
 * alert-rule framework; until then the party phases send through here.
 */
class ManagerAlertService
{
    public function notifyManagersAndOwners(string $title, string $body): void
    {
        $this->notifyRoles(['owner', 'manager'], $title, $body);
    }

    /**
     * In-app alert to every active user holding one of the named roles.
     *
     * @param  list<string>  $roleNames
     */
    public function notifyRoles(array $roleNames, string $title, string $body): void
    {
        User::query()
            ->active()
            ->whereHas('roles', fn ($roles) => $roles->whereIn('name', $roleNames))
            ->get()
            ->each(fn (User $recipient) => Notification::make()
                ->title($title)
                ->body($body)
                ->sendToDatabase($recipient));
    }
}
