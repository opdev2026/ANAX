<?php

namespace App\Filament\Resources\PurchaseOrders\Actions;

use App\Enums\PurchaseOrderState;
use App\Filament\Components\MoneyInput;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Resources\PurchaseOrders\Schemas\PurchaseOrderForm;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\ApproverResolver;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Purchasing\PurchasingException;
use App\Services\Purchasing\VendorDepositService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Header actions of the purchase order view. Each one calls PurchaseOrderService; visibility checks the permission
 * and the state, and the approval buttons also check the approver scope, so a creator never sees Approve.
 */
class PurchaseOrderActions
{
    public static function submit(): Action
    {
        return Action::make('submit')
            ->label('Submit')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->requiresConfirmation()
            ->visible(fn (PurchaseOrder $record): bool => auth()->user()?->can('submit', $record) ?? false)
            ->action(function (PurchaseOrder $record, PurchaseOrderService $purchaseOrders): void {
                try {
                    $submitted = $purchaseOrders->submit(auth()->user(), $record);

                    Notification::make()
                        ->title($submitted->state === PurchaseOrderState::Approved ? 'Approved within your limit' : 'Sent for approval')
                        ->success()
                        ->send();
                } catch (PurchasingException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function approve(): Action
    {
        return Action::make('approve')
            ->label('Approve')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (PurchaseOrder $record): bool => self::canDecide($record))
            ->action(function (PurchaseOrder $record, PurchaseOrderService $purchaseOrders): void {
                try {
                    $purchaseOrders->approve(auth()->user(), $record);

                    Notification::make()->title('Purchase order approved')->success()->send();
                } catch (PurchasingException|ApprovalException $exception) {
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
                Textarea::make('reason')->required()->rows(3)->maxLength(1000),
            ])
            ->visible(fn (PurchaseOrder $record): bool => self::canDecide($record))
            ->action(function (PurchaseOrder $record, array $data, PurchaseOrderService $purchaseOrders): void {
                try {
                    $purchaseOrders->reject(auth()->user(), $record, (string) $data['reason']);

                    Notification::make()->title('Purchase order returned to draft')->success()->send();
                } catch (PurchasingException|ApprovalException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function send(): Action
    {
        return Action::make('send')
            ->label('Send to vendor')
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('primary')
            ->visible(fn (PurchaseOrder $record): bool => auth()->user()?->can('send', $record) ?? false)
            ->schema(function (PurchaseOrder $record): array {
                $record->loadMissing('vendor.contacts');

                $emails = $record->vendor->contacts
                    ->filter(fn ($contact): bool => filled($contact->email))
                    ->mapWithKeys(fn ($contact): array => [$contact->email => $contact->name.' <'.$contact->email.'>'])
                    ->all();

                return [
                    Select::make('recipients')
                        ->label('Send to')
                        ->multiple()
                        ->required()
                        ->options($emails)
                        ->default(array_keys(array_filter($emails, fn (string $label): bool => true)))
                        ->helperText('Vendor contacts marked to receive purchase orders are selected by default.'),
                    Textarea::make('message')->rows(3)->maxLength(2000),
                ];
            })
            ->action(function (PurchaseOrder $record, array $data, PurchaseOrderService $purchaseOrders): void {
                try {
                    $purchaseOrders->send(auth()->user(), $record, array_values($data['recipients']), $data['message'] ?? null);

                    Notification::make()->title('Purchase order sent to the vendor')->success()->send();
                } catch (PurchasingException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function revise(): Action
    {
        return Action::make('revise')
            ->label('Revise')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('warning')
            ->visible(fn (PurchaseOrder $record): bool => auth()->user()?->can('revise', $record) ?? false)
            ->fillForm(fn (PurchaseOrder $record): array => [
                'expected_date' => $record->expected_date?->toDateString(),
                'lines' => $record->lines->map(fn ($line): array => [
                    'id' => $line->getKey(),
                    'product_id' => $line->product_id,
                    'product_unit_id' => $line->product_unit_id,
                    'uom_qty' => (float) $line->uom_qty,
                    'unit_cost_cents' => $line->unit_cost_cents,
                    'vendor_part_number' => $line->vendor_part_number,
                ])->values()->all(),
            ])
            ->schema(fn (PurchaseOrder $record): array => [
                Textarea::make('reason')->required()->rows(2)->maxLength(1000),
                DatePicker::make('expected_date'),
                Hidden::make('type')->default($record->type->value),
                Repeater::make('lines')
                    ->defaultItems(0)
                    ->addActionLabel('Add line')
                    ->schema(PurchaseOrderForm::lineSchema()),
            ])
            ->action(function (PurchaseOrder $record, array $data, PurchaseOrderService $purchaseOrders): void {
                try {
                    $revised = $purchaseOrders->revise(
                        auth()->user(),
                        $record,
                        ['expected_date' => $data['expected_date'] ?? null, 'type' => $record->type->value],
                        array_values($data['lines'] ?? []),
                        $record->charges->map(fn ($charge): array => [
                            'type' => $charge->type->value,
                            'description' => $charge->description,
                            'vendor_id' => $charge->vendor_id,
                            'estimated_cents' => $charge->estimated_cents,
                            'allocation_basis' => $charge->allocation_basis->value,
                        ])->values()->all(),
                        (string) $data['reason'],
                    );

                    Notification::make()
                        ->title('Revision '.$revised->revision.' saved'.($revised->state === PurchaseOrderState::AwaitingApproval ? '; it needs approval again' : ''))
                        ->success()
                        ->send();
                } catch (PurchasingException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function recordDeposit(): Action
    {
        return Action::make('recordDeposit')
            ->label('Record deposit')
            ->icon(Heroicon::OutlinedBanknotes)
            ->visible(fn (PurchaseOrder $record): bool => (auth()->user()?->can('create_vendor_deposit') ?? false)
                && in_array($record->state, [PurchaseOrderState::Approved, PurchaseOrderState::Sent, PurchaseOrderState::PartlyReceived, PurchaseOrderState::Received], true))
            ->schema([
                MoneyInput::make('amount_cents')->label('Amount')->required(),
                Select::make('method')
                    ->options(['check' => 'Check', 'ach' => 'ACH', 'card' => 'Card', 'wire' => 'Wire'])
                    ->required(),
                DatePicker::make('paid_on')->default(now()->toDateString())->required(),
                Textarea::make('reference')->rows(1)->maxLength(255),
            ])
            ->action(function (PurchaseOrder $record, array $data, VendorDepositService $deposits): void {
                try {
                    $deposit = $deposits->record(auth()->user(), [
                        'purchase_order_id' => $record->getKey(),
                        'amount_cents' => (int) $data['amount_cents'],
                        'method' => $data['method'],
                        'paid_on' => $data['paid_on'],
                        'reference' => $data['reference'] ?? null,
                    ]);

                    Notification::make()->title("Deposit {$deposit->number} recorded")->success()->send();
                } catch (PurchasingException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function shortClose(): Action
    {
        return Action::make('shortClose')
            ->label('Short close')
            ->icon(Heroicon::OutlinedArchiveBoxXMark)
            ->color('warning')
            ->visible(fn (PurchaseOrder $record): bool => auth()->user()?->can('close', $record) ?? false)
            ->schema([
                Textarea::make('reason')->required()->rows(2)->maxLength(1000),
            ])
            ->action(function (PurchaseOrder $record, array $data, PurchaseOrderService $purchaseOrders): void {
                try {
                    $purchaseOrders->shortClose(auth()->user(), $record, (string) $data['reason']);

                    Notification::make()->title('Open quantity released')->success()->send();
                } catch (PurchasingException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label('Cancel order')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (PurchaseOrder $record): bool => (auth()->user()?->can('cancel', $record) ?? false)
                && $record->lines()->where('qty_received_base', '>', 0)->doesntExist())
            ->schema([
                Textarea::make('reason')->required()->rows(2)->maxLength(1000),
            ])
            ->action(function (PurchaseOrder $record, array $data, PurchaseOrderService $purchaseOrders): void {
                try {
                    $purchaseOrders->cancel(auth()->user(), $record, (string) $data['reason']);

                    Notification::make()->title('Purchase order cancelled')->success()->send();
                } catch (PurchasingException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    public static function duplicate(): Action
    {
        return Action::make('duplicate')
            ->label('Duplicate')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->color('gray')
            ->visible(fn (): bool => auth()->user()?->can('create_purchase_order') ?? false)
            ->action(function (PurchaseOrder $record, PurchaseOrderService $purchaseOrders) {
                try {
                    $copy = $purchaseOrders->duplicate(auth()->user(), $record);

                    return redirect(PurchaseOrderResource::getUrl('view', ['record' => $copy]));
                } catch (PurchasingException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }

                return null;
            });
    }

    /**
     * Opens the printable document in a new tab. It shows costs, so it needs view_cost.
     */
    public static function print(): Action
    {
        return Action::make('print')
            ->label('Print / download')
            ->icon(Heroicon::OutlinedPrinter)
            ->visible(fn (): bool => auth()->user()?->can('view_cost') ?? false)
            ->url(fn (PurchaseOrder $record): string => route('filament.admin.purchase-orders.document', $record), shouldOpenInNewTab: true);
    }

    /**
     * The approve and reject buttons: the approver must hold the rule's permission, may not be the creator, and must
     * be in the scope of the pending request (its limit and any delegation).
     */
    public static function canDecide(PurchaseOrder $record): bool
    {
        $user = auth()->user();

        if (! $user instanceof User || $record->state !== PurchaseOrderState::AwaitingApproval) {
            return false;
        }

        if (! $user->can('approve_purchase_order_over_value') || (int) $record->created_by === (int) $user->getKey()) {
            return false;
        }

        $pending = $record->pendingApproval();

        return $pending !== null && app(ApproverResolver::class)->canDecide($pending, $user);
    }
}
