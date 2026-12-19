<?php

namespace App\Filament\Resources\Disposals\Actions;

use App\Enums\ApprovalRuleKey;
use App\Enums\DisposalState;
use App\Models\Disposal;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\ApprovalVisibility;
use App\Services\Inventory\InventoryException;
use App\Services\InventoryControl\DisposalService;
use App\Services\InventoryControl\InventoryControlException;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\File\UploadedFile as SymfonyUploadedFile;

/**
 * Disposal workflow actions. Submitting takes the photo a reason or disposal type requires.
 */
class DisposalActions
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
        return Action::make('submitDisposal')
            ->label('Submit for approval')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->requiresConfirmation()
            ->visible(fn (Disposal $record): bool => $record->state === DisposalState::Draft && (bool) auth()->user()?->can('create_disposal'))
            ->schema([
                FileUpload::make('photo')
                    ->label('Photo (required for damaged or expired stock)')
                    ->image()
                    ->disk('local')
                    ->directory('tmp/disposal-photos')
                    ->storeFiles(false),
            ])
            ->action(function (Disposal $record, array $data, DisposalService $disposals): void {
                try {
                    $photo = $data['photo'] ?? null;
                    $disposals->submit(auth()->user(), $record, $photo instanceof SymfonyUploadedFile ? $photo : null);

                    Notification::make()->title('Submitted for approval')->success()->send();
                } catch (InventoryControlException|InventoryException|ApprovalException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function approve(): Action
    {
        return Action::make('approveDisposal')
            ->label('Approve')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (Disposal $record, mixed $livewire): bool => $record->state === DisposalState::PendingApproval
                && ApprovalVisibility::canDecide($record->approvalRequests->first(), $livewire, ApprovalRuleKey::WriteOff->permissionName()))
            ->action(function (Disposal $record, DisposalService $disposals): void {
                self::run(fn () => $disposals->approve(auth()->user(), $record), 'Disposal approved and posted');
            });
    }

    public static function reject(): Action
    {
        return Action::make('rejectDisposal')
            ->label('Reject')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Disposal $record, mixed $livewire): bool => $record->state === DisposalState::PendingApproval
                && ApprovalVisibility::canDecide($record->approvalRequests->first(), $livewire, ApprovalRuleKey::WriteOff->permissionName()))
            ->schema([
                Textarea::make('reason')->label('Reason')->required()->rows(2),
            ])
            ->action(function (Disposal $record, array $data, DisposalService $disposals): void {
                self::run(fn () => $disposals->reject(auth()->user(), $record, (string) $data['reason']), 'Disposal rejected');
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
