<?php

namespace App\Filament\Resources\Transfers\Actions;

use App\Enums\TransferState;
use App\Models\Transfer;
use App\Services\Approvals\ApprovalException;
use App\Services\Inventory\InventoryException;
use App\Services\InventoryControl\InventoryControlException;
use App\Services\InventoryControl\TransferService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

class TransferActions
{
    /**
     * @return array<int, Action>
     */
    public static function all(): array
    {
        return [
            self::ship(),
            self::cancel(),
        ];
    }

    public static function ship(): Action
    {
        return Action::make('shipTransfer')
            ->label('Ship')
            ->icon(Heroicon::OutlinedTruck)
            ->color('primary')
            ->requiresConfirmation()
            ->visible(fn (Transfer $record): bool => $record->state === TransferState::Draft && (bool) auth()->user()?->can('ship_transfer'))
            ->action(function (Transfer $record, TransferService $transfers): void {
                self::run(fn () => $transfers->ship(auth()->user(), $record), 'Transfer shipped');
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancelTransfer')
            ->label('Cancel')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (Transfer $record): bool => in_array($record->state, [TransferState::Draft, TransferState::InTransit], true)
                && (bool) auth()->user()?->can('cancel_transfer'))
            ->action(function (Transfer $record, TransferService $transfers): void {
                self::run(fn () => $transfers->cancel(auth()->user(), $record), 'Transfer cancelled');
            });
    }

    private static function run(callable $call, string $success): void
    {
        try {
            $call();

            Notification::make()->title($success)->success()->send();
        } catch (InventoryControlException|InventoryException|ApprovalException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }
}
