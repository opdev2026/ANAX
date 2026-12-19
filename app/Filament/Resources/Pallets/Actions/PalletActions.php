<?php

namespace App\Filament\Resources\Pallets\Actions;

use App\Enums\PalletStatus;
use App\Models\Location;
use App\Models\Pallet;
use App\Services\Inventory\PalletService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Move and dissolve for a pallet. Each action calls PalletService; visibility mirrors the permission and status.
 */
class PalletActions
{
    public static function move(): Action
    {
        return Action::make('movePallet')
            ->label('Move pallet')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->visible(fn (Pallet $record): bool => (bool) auth()->user()?->can('move_pallet')
                && in_array($record->status, [PalletStatus::Open, PalletStatus::Closed], true))
            ->schema([
                Select::make('location_id')
                    ->label('Destination')
                    ->options(fn (Pallet $record): array => Location::query()
                        ->where('warehouse_id', $record->warehouse_id)
                        ->orderBy('code')
                        ->pluck('code', 'id')
                        ->all())
                    ->searchable()
                    ->required(),
            ])
            ->action(function (Pallet $record, array $data, PalletService $pallets): void {
                $destination = Location::query()->findOrFail((int) $data['location_id']);

                $pallets->moveWhole(auth()->user(), $record, $destination);

                Notification::make()->title('Pallet moved')->success()->send();
            });
    }

    public static function dissolve(): Action
    {
        return Action::make('dissolvePallet')
            ->label('Dissolve pallet')
            ->icon(Heroicon::OutlinedArrowsPointingOut)
            ->color('warning')
            ->visible(fn (Pallet $record): bool => (bool) auth()->user()?->can('dissolve_pallet')
                && in_array($record->status, [PalletStatus::Open, PalletStatus::Closed], true))
            ->requiresConfirmation()
            ->modalDescription('The stock stays where it is as loose stock, and this pallet is closed for good.')
            ->action(function (Pallet $record, PalletService $pallets): void {
                $pallets->dissolve(auth()->user(), $record);

                Notification::make()->title('Pallet dissolved')->success()->send();
            });
    }
}
