<?php

namespace App\Filament\Resources\Lots\Actions;

use App\Models\Lot;
use App\Services\Inventory\InventoryService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/**
 * Hold, release and expiry correction for a lot. Each action calls InventoryService; visibility mirrors the permission.
 */
class LotActions
{
    public static function placeOnHold(): Action
    {
        return Action::make('placeLotOnHold')
            ->label('Place on hold')
            ->icon(Heroicon::OutlinedPauseCircle)
            ->color('warning')
            ->visible(fn (Lot $record): bool => (bool) auth()->user()?->can('hold_lot') && ! $record->is_on_hold)
            ->schema([
                Textarea::make('reason')->required()->maxLength(1000),
            ])
            ->action(function (Lot $record, array $data, InventoryService $inventory): void {
                $inventory->placeLotOnHold(auth()->user(), $record, (string) $data['reason']);

                Notification::make()->title('Lot placed on hold')->success()->send();
            });
    }

    public static function releaseHold(): Action
    {
        return Action::make('releaseLotHold')
            ->label('Release hold')
            ->icon(Heroicon::OutlinedPlayCircle)
            ->color('success')
            ->visible(fn (Lot $record): bool => (bool) auth()->user()?->can('hold_lot') && $record->is_on_hold)
            ->requiresConfirmation()
            ->action(function (Lot $record, InventoryService $inventory): void {
                $inventory->releaseLotHold(auth()->user(), $record);

                Notification::make()->title('Lot hold released')->success()->send();
            });
    }

    public static function correctExpiry(): Action
    {
        return Action::make('correctExpiry')
            ->label('Correct expiry')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->visible(fn (Lot $record): bool => (bool) auth()->user()?->can('correct_lot_expiry'))
            ->schema([
                DatePicker::make('expires_on')->label('Expiry date')->native(false),
                Textarea::make('reason')->required()->maxLength(1000),
            ])
            ->action(function (Lot $record, array $data, InventoryService $inventory): void {
                $expiry = filled($data['expires_on'] ?? null) ? Carbon::parse($data['expires_on']) : null;

                $inventory->correctLotExpiry(auth()->user(), $record, $expiry, (string) $data['reason']);

                Notification::make()->title('Expiry corrected')->success()->send();
            });
    }
}
