<?php

namespace App\Filament\Resources\Vendors\Actions;

use App\Enums\VendorStatus;
use App\Models\Vendor;
use App\Services\Vendors\VendorService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Hold and release for vendors. Each action calls VendorService; visibility only mirrors the permission.
 */
class VendorActions
{
    public static function placeOnHold(): Action
    {
        return Action::make('placeOnHold')
            ->label('Place on hold')
            ->icon(Heroicon::OutlinedPauseCircle)
            ->color('warning')
            ->visible(fn (Vendor $record): bool => (bool) auth()->user()?->can('hold_vendor')
                && $record->status !== VendorStatus::OnHold)
            ->schema([
                Textarea::make('reason')->required()->maxLength(1000),
            ])
            ->action(function (Vendor $record, array $data, VendorService $vendors): void {
                $vendors->placeOnHold(auth()->user(), $record, (string) $data['reason']);

                Notification::make()->title('Vendor placed on hold')->success()->send();
            });
    }

    public static function releaseHold(): Action
    {
        return Action::make('releaseHold')
            ->label('Release hold')
            ->icon(Heroicon::OutlinedPlayCircle)
            ->color('success')
            ->visible(fn (Vendor $record): bool => (bool) auth()->user()?->can('hold_vendor')
                && $record->status === VendorStatus::OnHold)
            ->requiresConfirmation()
            ->action(function (Vendor $record, VendorService $vendors): void {
                $vendors->releaseHold(auth()->user(), $record);

                Notification::make()->title('Hold released')->success()->send();
            });
    }
}
