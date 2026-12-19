<?php

namespace App\Filament\Resources\StockCounts\Actions;

use App\Enums\StockCountState;
use App\Models\ReasonCode;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\User;
use App\Services\Approvals\ApprovalException;
use App\Services\Inventory\InventoryException;
use App\Services\InventoryControl\InventoryControlException;
use App\Services\InventoryControl\StockCountService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Count workflow actions. Each calls StockCountService; visibility checks the permission and the state of the count.
 */
class StockCountActions
{
    /**
     * @return array<int, Action>
     */
    public static function all(): array
    {
        return [
            self::start(),
            self::submitForReview(),
            self::approve(),
            self::post(),
            self::cancel(),
        ];
    }

    public static function start(): Action
    {
        return self::make('startCount', 'Start count', Heroicon::OutlinedPlay, 'primary', 'start_stock_count', [StockCountState::Scheduled])
            ->requiresConfirmation()
            ->action(fn (StockCount $record, StockCountService $counts) => self::run(fn () => $counts->start(auth()->user(), $record), 'Count started'));
    }

    public static function submitForReview(): Action
    {
        return self::make('submitCount', 'Send to review', Heroicon::OutlinedPaperAirplane, 'primary', 'start_stock_count', [StockCountState::Counting])
            ->requiresConfirmation()
            ->action(fn (StockCount $record, StockCountService $counts) => self::run(fn () => $counts->submitForReview(auth()->user(), $record), 'Count sent to review'));
    }

    public static function approve(): Action
    {
        return self::make('approveCount', 'Approve variances', Heroicon::OutlinedCheckBadge, 'success', 'approve_count_variance', [StockCountState::Review])
            ->requiresConfirmation()
            ->action(fn (StockCount $record, StockCountService $counts) => self::run(fn () => $counts->approve(auth()->user(), $record), 'Count approved or sent for owner approval'));
    }

    public static function post(): Action
    {
        return self::make('postCount', 'Post count', Heroicon::OutlinedBanknotes, 'success', 'post_stock_count', [StockCountState::Approved])
            ->requiresConfirmation()
            ->action(fn (StockCount $record, StockCountService $counts) => self::run(fn () => $counts->post(auth()->user(), $record), 'Count posted'));
    }

    public static function cancel(): Action
    {
        return self::make('cancelCount', 'Cancel count', Heroicon::OutlinedNoSymbol, 'danger', 'cancel_stock_count', [
            StockCountState::Scheduled, StockCountState::Counting, StockCountState::Review, StockCountState::Approved,
        ])
            ->requiresConfirmation()
            ->action(fn (StockCount $record, StockCountService $counts) => self::run(fn () => $counts->cancel(auth()->user(), $record), 'Count cancelled and bins released'));
    }

    /**
     * Manager sets the reason code of a variance line (required before approval).
     */
    public static function setLineReason(): Action
    {
        return Action::make('setLineReason')
            ->label('Reason')
            ->icon(Heroicon::OutlinedTag)
            ->visible(fn (StockCountLine $record): bool => self::lineInReview($record) && (bool) auth()->user()?->can('start_stock_count'))
            ->schema([
                Select::make('reason_code_id')
                    ->label('Reason')
                    ->options(fn (): array => ReasonCode::query()->where('type', 'adjustment')->where('is_active', true)->pluck('name', 'id')->all())
                    ->required(),
            ])
            ->action(function (StockCountLine $record, array $data, StockCountService $counts): void {
                self::run(fn () => $counts->setLineReason(auth()->user(), $record, ReasonCode::query()->findOrFail($data['reason_code_id'])), 'Reason saved');
            });
    }

    /**
     * Manager sends a line back to a different counter for a second count.
     */
    public static function requestRecount(): Action
    {
        return Action::make('requestRecount')
            ->label('Request recount')
            ->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (StockCountLine $record): bool => self::lineOpenForRecount($record) && (bool) auth()->user()?->can('start_stock_count'))
            ->schema([
                Select::make('recounter_id')
                    ->label('Recount by')
                    ->options(fn (): array => User::query()->active()->permission('record_stock_count')->orderBy('name')->pluck('name', 'id')->all())
                    ->required(),
            ])
            ->action(function (StockCountLine $record, array $data, StockCountService $counts): void {
                self::run(fn () => $counts->requestRecount(auth()->user(), $record, User::query()->findOrFail($data['recounter_id'])), 'Recount requested');
            });
    }

    /**
     * Manager accepts a counted quantity as final, without a recount.
     */
    public static function acceptCount(): Action
    {
        return Action::make('acceptCount')
            ->label('Accept count')
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (StockCountLine $record): bool => self::lineOpenForRecount($record) && (bool) auth()->user()?->can('start_stock_count'))
            ->action(function (StockCountLine $record, StockCountService $counts): void {
                self::run(fn () => $counts->acceptCount(auth()->user(), $record), 'Count accepted');
            });
    }

    /**
     * @param  list<StockCountState>  $states
     */
    private static function make(string $name, string $label, string|\BackedEnum $icon, string $color, string $permission, array $states): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->visible(fn (StockCount $record): bool => in_array($record->state, $states, true)
                && (bool) auth()->user()?->can($permission));
    }

    private static function lineInReview(StockCountLine $line): bool
    {
        return $line->stockCount?->state === StockCountState::Review;
    }

    private static function lineOpenForRecount(StockCountLine $line): bool
    {
        return in_array($line->stockCount?->state, [StockCountState::Counting, StockCountState::Review], true)
            && $line->counted_qty !== null
            && $line->status?->value !== 'final';
    }

    /**
     * Runs a service call and reports its refusal as a notification instead of an error page.
     */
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
