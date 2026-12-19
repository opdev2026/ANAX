<?php

namespace App\Filament\Resources\Locations\Actions;

use App\Models\Location;
use App\Services\Inventory\LocationService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Freeze and unfreeze for a location. Each calls LocationService; visibility mirrors freeze_location.
 */
class LocationActions
{
    public static function freeze(): Action
    {
        return Action::make('freezeLocation')
            ->label('Freeze location')
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('warning')
            ->visible(fn (Location $record): bool => (bool) auth()->user()?->can('freeze_location') && ! $record->is_frozen)
            ->requiresConfirmation()
            ->modalDescription('Stock cannot be received or moved into this location while it is frozen. Stock already here stays put.')
            ->action(function (Location $record, LocationService $locations): void {
                $locations->setFrozen(auth()->user(), $record, true);

                Notification::make()->title('Location frozen')->success()->send();
            });
    }

    public static function unfreeze(): Action
    {
        return Action::make('unfreezeLocation')
            ->label('Unfreeze location')
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('success')
            ->visible(fn (Location $record): bool => (bool) auth()->user()?->can('freeze_location') && $record->is_frozen)
            ->requiresConfirmation()
            ->action(function (Location $record, LocationService $locations): void {
                $locations->setFrozen(auth()->user(), $record, false);

                Notification::make()->title('Location unfrozen')->success()->send();
            });
    }
}
