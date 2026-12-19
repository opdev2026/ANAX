<?php

namespace App\Filament\Resources\StockAdjustments\Actions;

use App\Enums\AdjustmentState;
use App\Enums\ApprovalRuleKey;
use App\Models\StockAdjustment;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\ApprovalVisibility;
use App\Services\Inventory\InventoryException;
use App\Services\InventoryControl\AdjustmentService;
use App\Services\InventoryControl\InventoryControlException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Adjustment workflow actions. Visibility uses the state and the approval scope (no per-row queries on lists).
 */
class StockAdjustmentActions
{
    /**
     * @return array<int, Action>
     */
    public static function all(): array
    {
        return [
            self::submit(),
            self::approve(),
            self::reject(),
        ];
    }

    public static function submit(): Action
    {
        return Action::make('submitAdjustment')
            ->label('Submit for approval')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->requiresConfirmation()
            ->visible(fn (StockAdjustment $record): bool => $record->state === AdjustmentState::Draft
                && (bool) auth()->user()?->can('create_stock_adjustment'))
            ->action(function (StockAdjustment $record, AdjustmentService $adjustments): void {
                self::run(fn () => $adjustments->submit(auth()->user(), $record), 'Submitted for approval');
            });
    }

    public static function approve(): Action
    {
        return Action::make('approveAdjustment')
            ->label('Approve')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (StockAdjustment $record, mixed $livewire): bool => $record->state === AdjustmentState::PendingApproval
                && ApprovalVisibility::canDecide($record->approvalRequests->first(), $livewire, ApprovalRuleKey::StockAdjustmentOverValue->permissionName()))
            ->action(function (StockAdjustment $record, AdjustmentService $adjustments): void {
                self::run(fn () => $adjustments->approve(auth()->user(), $record), 'Adjustment approved and posted');
            });
    }

    public static function reject(): Action
    {
        return Action::make('rejectAdjustment')
            ->label('Reject')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (StockAdjustment $record, mixed $livewire): bool => $record->state === AdjustmentState::PendingApproval
                && ApprovalVisibility::canDecide($record->approvalRequests->first(), $livewire, ApprovalRuleKey::StockAdjustmentOverValue->permissionName()))
            ->schema([
                Textarea::make('reason')->label('Reason')->required()->rows(2),
            ])
            ->action(function (StockAdjustment $record, array $data, AdjustmentService $adjustments): void {
                self::run(fn () => $adjustments->reject(auth()->user(), $record, (string) $data['reason']), 'Adjustment rejected');
            });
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
