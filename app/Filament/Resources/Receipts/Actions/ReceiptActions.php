<?php

namespace App\Filament\Resources\Receipts\Actions;

use App\Models\Receipt;
use App\Services\Receiving\ReceivingException;
use App\Services\Receiving\ReceivingService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Header actions of a receipt. Each one calls ReceivingService; visibility checks the permission and the state.
 */
class ReceiptActions
{
    public static function confirm(): Action
    {
        return Action::make('confirmReceipt')
            ->label('Confirm receipt')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('primary')
            ->requiresConfirmation()
            ->visible(fn (Receipt $record): bool => auth()->user()?->can('confirm', $record) ?? false)
            ->action(function (Receipt $record, ReceivingService $receiving): void {
                try {
                    $receiving->confirm(auth()->user(), $record);

                    Notification::make()->title('Receipt confirmed')->success()->send();
                } catch (ReceivingException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function void(): Action
    {
        return Action::make('voidReceipt')
            ->label('Void receipt')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (Receipt $record): bool => auth()->user()?->can('void', $record) ?? false)
            ->schema([
                Textarea::make('reason')->label('Reason')->required()->rows(2),
            ])
            ->action(function (Receipt $record, array $data, ReceivingService $receiving): void {
                try {
                    $receiving->voidReceipt(auth()->user(), $record, (string) $data['reason']);

                    Notification::make()->title('Receipt voided')->success()->send();
                } catch (ReceivingException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }
}
