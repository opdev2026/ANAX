<?php

namespace App\Filament\Resources\ApprovalRequests\Actions;

use App\Filament\Resources\ApprovalRequests\Concerns\ResolvesApprovalDecisions;
use App\Models\ApprovalRequest;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\ApprovalService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

class ApprovalDecisionActions
{
    public static function approve(): Action
    {
        return Action::make('approve')
            ->label('Approve')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (ApprovalRequest $record, Component $livewire): bool => self::canDecide($record, $livewire))
            ->action(function (ApprovalRequest $record, ApprovalService $approvals): void {
                try {
                    $approvals->approve($record, auth()->user());
                    $record->refresh(); // the service decides a locked copy; refresh so the page shows the new status

                    Notification::make()->title('Approved')->success()->send();
                } catch (ApprovalException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function reject(): Action
    {
        return Action::make('reject')
            ->label('Reject')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->schema([
                Textarea::make('reason')
                    ->label('Reason')
                    ->required()
                    ->rows(3)
                    ->maxLength(1000),
            ])
            ->visible(fn (ApprovalRequest $record, Component $livewire): bool => self::canDecide($record, $livewire))
            ->action(function (ApprovalRequest $record, array $data, ApprovalService $approvals): void {
                try {
                    $approvals->reject($record, auth()->user(), $data['reason']);
                    $record->refresh();

                    Notification::make()->title('Rejected')->success()->send();
                } catch (ApprovalException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    /**
     * Uses the page's once-per-request approval scope when it has one; falls back to the policy elsewhere.
     */
    private static function canDecide(ApprovalRequest $record, Component $livewire): bool
    {
        if (in_array(ResolvesApprovalDecisions::class, class_uses_recursive($livewire), true)) {
            return $livewire->approvalDecisionScope()->allows($record);
        }

        return auth()->user()?->can('approve', $record) ?? false;
    }
}
