<?php

namespace App\Filament\Resources\Recalls\Actions;

use App\Enums\RecallState;
use App\Models\Recall;
use App\Services\Expiry\ExpiryCloseoutException;
use App\Services\Inventory\InventoryException;
use App\Services\Recall\RecallService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Recall workflow actions. Each is shown only while the recall is open and the user holds the permission for it.
 */
class RecallActions
{
    public static function holdLots(): Action
    {
        return Action::make('holdRecallLots')
            ->label('Hold recalled stock')
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('warning')
            ->requiresConfirmation()
            ->visible(fn (Recall $record): bool => $record->state === RecallState::Open && (bool) Auth::user()?->can('hold_lot'))
            ->action(function (Recall $record, RecallService $recalls): void {
                try {
                    $result = $recalls->holdLots(Auth::user(), $record);

                    Notification::make()->title("Held {$result['held']} lot(s), skipped {$result['skipped']}")->success()->send();
                } catch (ExpiryCloseoutException|InventoryException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function notifyCustomers(): Action
    {
        return Action::make('notifyRecallCustomers')
            ->label('Notify customers')
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('primary')
            ->requiresConfirmation()
            ->visible(fn (Recall $record): bool => $record->state !== RecallState::Closed && (bool) Auth::user()?->can('notify_recall_customers'))
            ->action(function (Recall $record, RecallService $recalls): void {
                try {
                    $result = $recalls->notifyCustomers(Auth::user(), $record);

                    Notification::make()->title("Notified {$result['sent']} customer(s), {$result['skipped']} without an address")->success()->send();
                } catch (ExpiryCloseoutException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function close(): Action
    {
        return Action::make('closeRecall')
            ->label('Close recall')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('gray')
            ->requiresConfirmation()
            ->visible(fn (Recall $record): bool => $record->state !== RecallState::Closed && (bool) Auth::user()?->can('close_recall'))
            ->action(function (Recall $record, RecallService $recalls): void {
                try {
                    $recalls->close(Auth::user(), $record);

                    Notification::make()->title('Recall closed')->success()->send();
                } catch (ExpiryCloseoutException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function returnToVendor(): Action
    {
        return Action::make('recallReturnToVendor')
            ->label('Return to vendor')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->requiresConfirmation()
            ->visible(fn (Recall $record): bool => $record->state !== RecallState::Closed && (bool) Auth::user()?->can('create_recall'))
            ->action(function (Recall $record, RecallService $recalls): void {
                try {
                    $recalls->returnToVendor(Auth::user(), $record);

                    Notification::make()->title('Vendor return recorded')->success()->send();
                } catch (ExpiryCloseoutException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function refreshCustomers(): Action
    {
        return Action::make('refreshRecallCustomers')
            ->label('Refresh customers')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->visible(fn (Recall $record): bool => $record->state !== RecallState::Closed && (bool) Auth::user()?->can('view_any_recall'))
            ->action(function (Recall $record, RecallService $recalls): void {
                $recalls->refreshCustomers($record);

                Notification::make()->title('Customer list refreshed')->success()->send();
            });
    }
}
