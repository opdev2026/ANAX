<?php

namespace App\Filament\Resources\Lots\Actions;

use App\Enums\LotStage;
use App\Filament\Components\MoneyInput;
use App\Filament\Pages\LotTrace;
use App\Models\Lot;
use App\Services\Expiry\ExpiryCloseoutException;
use App\Services\Expiry\LotStagingService;
use App\Services\Inventory\InventoryException;
use App\Services\Pricing\MarkdownService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Expiry actions on a lot: a manual markdown, a move to closeout and a link to the lot trace.
 */
class LotExpiryActions
{
    public static function applyMarkdown(): Action
    {
        return Action::make('applyLotMarkdown')
            ->label('Markdown')
            ->icon(Heroicon::OutlinedTag)
            ->color('warning')
            ->visible(fn (Lot $record): bool => $record->stage->isSellable() && (bool) Auth::user()?->can('apply_lot_markdown'))
            ->schema([
                TextInput::make('percent')->label('Discount %')->numeric()->required()->minValue(0.01)->maxValue(99.99),
            ])
            ->action(function (Lot $record, array $data, MarkdownService $markdowns): void {
                try {
                    $markdowns->applyManual(Auth::user(), $record, (float) $data['percent']);

                    Notification::make()->title('Markdown applied')->success()->send();
                } catch (ExpiryCloseoutException|InventoryException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function moveToCloseout(): Action
    {
        return Action::make('moveLotToCloseout')
            ->label('Move to closeout')
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color('warning')
            ->requiresConfirmation()
            ->visible(fn (Lot $record): bool => in_array($record->stage, [LotStage::Available, LotStage::ShortDated], true)
                && (bool) Auth::user()?->can('move_lot_to_closeout'))
            ->schema([
                TextInput::make('closeout_price')->label('Closeout price (optional)')->numeric()->minValue(0.01),
            ])
            ->action(function (Lot $record, array $data, LotStagingService $staging): void {
                try {
                    $price = isset($data['closeout_price']) && $data['closeout_price'] !== null
                        ? MoneyInput::dollarsToCents($data['closeout_price'])
                        : null;

                    $staging->moveToCloseout(Auth::user(), $record, $price);

                    Notification::make()->title('Lot moved to closeout')->success()->send();
                } catch (ExpiryCloseoutException|InventoryException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function trace(): Action
    {
        return Action::make('traceLot')
            ->label('Trace')
            ->icon(Heroicon::OutlinedMagnifyingGlass)
            ->color('gray')
            ->visible(fn (): bool => (bool) Auth::user()?->can('view_lot_trace'))
            ->url(fn (Lot $record): string => LotTrace::getUrl(['lot' => $record->getKey()]));
    }
}
