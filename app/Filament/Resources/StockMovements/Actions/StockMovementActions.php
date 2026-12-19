<?php

namespace App\Filament\Resources\StockMovements\Actions;

use App\Enums\MovementType;
use App\Models\StockMovement;
use App\Services\Inventory\InventoryService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Reversal of a ledger row: writes an opposite movement that links back to the original. Never edits the ledger.
 */
class StockMovementActions
{
    public static function reverse(): Action
    {
        return Action::make('reverse')
            ->label('Reverse')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('danger')
            ->visible(fn (StockMovement $record): bool => (bool) auth()->user()?->can('reverse_stock_movement')
                && $record->type !== MovementType::Reversal
                && $record->reversedBy === null)
            ->schema([
                Textarea::make('reason')->required()->maxLength(1000),
            ])
            ->action(function (StockMovement $record, array $data, InventoryService $inventory): void {
                $inventory->reverse(auth()->user(), $record, (string) $data['reason']);

                Notification::make()->title('Movement reversed')->success()->send();
            });
    }
}
