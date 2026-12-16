<?php

namespace App\Filament\Resources\Customers\Actions;

use App\Enums\CustomerStatus;
use App\Filament\Components\MoneyInput;
use App\Filament\Resources\ApprovalRequests\Concerns\ResolvesApprovalDecisions;
use App\Models\Customer;
use App\Models\PaymentTerm;
use App\Services\Customers\CreditRequestService;
use App\Services\Customers\CustomerMergeService;
use App\Services\Customers\CustomerService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Customer actions. Each one calls a service; visibility checks status and permission only (no queries per row).
 */
class CustomerActions
{
    /**
     * True when the signed-in user may decide this customer's pending wholesale approval. On pages that resolve
     * the approver scope once (ResolvesApprovalDecisions) this is pure PHP over the eager-loaded request, so the
     * requester never sees Approve on their own request and the list stays free of per-row queries.
     */
    public static function canDecideAccount(Customer $record, mixed $livewire): bool
    {
        if ($record->status !== CustomerStatus::PendingApproval) {
            return false;
        }

        $request = $record->pendingWholesaleApproval;

        if ($request === null) {
            return false;
        }

        if (is_object($livewire) && in_array(ResolvesApprovalDecisions::class, class_uses_recursive($livewire), true)) {
            return $livewire->approvalDecisionScope()->allows($request);
        }

        return (bool) auth()->user()?->can('approve_wholesale_account_approval')
            && (int) $request->requested_by !== (int) auth()->id();
    }

    public static function approveAccount(): Action
    {
        return Action::make('approveAccount')
            ->label('Approve account')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (Customer $record, mixed $livewire): bool => self::canDecideAccount($record, $livewire))
            ->requiresConfirmation()
            ->action(function (Customer $record, CustomerService $customers): void {
                $customers->approveWholesaleAccount(auth()->user(), $record);

                Notification::make()->title('Account approved')->success()->send();
            });
    }

    public static function rejectAccount(): Action
    {
        return Action::make('rejectAccount')
            ->label('Reject account')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Customer $record, mixed $livewire): bool => self::canDecideAccount($record, $livewire))
            ->schema([
                Textarea::make('reason')->required()->maxLength(1000),
            ])
            ->action(function (Customer $record, array $data, CustomerService $customers): void {
                $customers->rejectWholesaleAccount(auth()->user(), $record, (string) $data['reason']);

                Notification::make()->title('Account rejected')->success()->send();
            });
    }

    public static function placeOnHold(): Action
    {
        return Action::make('placeOnHold')
            ->label('Place on hold')
            ->icon(Heroicon::OutlinedPauseCircle)
            ->color('warning')
            ->visible(fn (Customer $record): bool => (bool) auth()->user()?->can('hold_customer')
                && $record->status === CustomerStatus::Active)
            ->schema([
                Textarea::make('reason')->required()->maxLength(1000),
            ])
            ->action(function (Customer $record, array $data, CustomerService $customers): void {
                $customers->placeOnHold(auth()->user(), $record, (string) $data['reason']);

                Notification::make()->title('Customer placed on hold')->success()->send();
            });
    }

    public static function releaseHold(): Action
    {
        return Action::make('releaseHold')
            ->label('Release hold')
            ->icon(Heroicon::OutlinedPlayCircle)
            ->color('success')
            ->visible(fn (Customer $record): bool => (bool) auth()->user()?->can('hold_customer')
                && $record->status === CustomerStatus::OnHold)
            ->requiresConfirmation()
            ->action(function (Customer $record, CustomerService $customers): void {
                $customers->releaseHold(auth()->user(), $record);

                Notification::make()->title('Hold released')->success()->send();
            });
    }

    /**
     * Sellers ask the owner for a limit and terms. The customer stays COD until the owner approves.
     */
    public static function requestCredit(): Action
    {
        return Action::make('requestCredit')
            ->label('Request credit')
            ->icon(Heroicon::OutlinedBanknotes)
            ->visible(fn (Customer $record): bool => (bool) auth()->user()?->can('create_credit_request')
                && $record->status === CustomerStatus::Active)
            ->schema([
                MoneyInput::make('requested_limit_cents')->label('Requested limit')->required(),
                Select::make('requested_payment_term_id')->label('Requested terms')
                    ->options(fn (): array => PaymentTerm::query()->where('is_active', true)->pluck('name', 'id')->all())
                    ->required(),
                Textarea::make('justification')->maxLength(2000),
                Textarea::make('trade_references')->label('Trade references')->maxLength(2000),
            ])
            ->action(function (Customer $record, array $data, CreditRequestService $credit): void {
                $credit->submit(
                    auth()->user(),
                    $record,
                    (int) $data['requested_limit_cents'],
                    PaymentTerm::query()->findOrFail($data['requested_payment_term_id']),
                    $data['justification'] ?? null,
                    filled($data['trade_references'] ?? null) ? ['references' => $data['trade_references']] : null,
                );

                Notification::make()->title('Credit request sent to the owner')->success()->send();
            });
    }

    /**
     * Duplicate clean-up: the duplicate's records move to the customer this page is for.
     */
    public static function merge(): Action
    {
        return Action::make('merge')
            ->label('Merge duplicate')
            ->icon(Heroicon::OutlinedArrowsPointingIn)
            ->color('gray')
            ->visible(fn (): bool => (bool) auth()->user()?->can('merge_customer'))
            ->schema([
                Select::make('duplicate_id')->label('Duplicate account')
                    ->options(fn (): array => Customer::query()->orderBy('display_name')->limit(200)->pluck('display_name', 'id')->all())
                    ->searchable()
                    ->required(),
            ])
            ->requiresConfirmation()
            ->action(function (Customer $record, array $data, CustomerMergeService $merges): void {
                $merges->merge(auth()->user(), $record, Customer::query()->findOrFail($data['duplicate_id']));

                Notification::make()->title('Duplicate merged and removed')->success()->send();
            });
    }
}
