<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Filament\Resources\PurchaseOrders\Actions\PurchaseOrderActions;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Warehouse\Pages\ReceivePurchaseOrder;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewPurchaseOrder extends ViewRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PurchaseOrderActions::submit(),
            PurchaseOrderActions::approve(),
            PurchaseOrderActions::reject(),
            PurchaseOrderActions::send(),
            PurchaseOrderActions::revise(),
            PurchaseOrderActions::recordDeposit(),
            PurchaseOrderActions::shortClose(),
            PurchaseOrderActions::cancel(),
            PurchaseOrderActions::duplicate(),
            PurchaseOrderActions::print(),
            Action::make('receive')
                ->label('Receive')
                ->icon(Heroicon::OutlinedInboxArrowDown)
                ->visible(fn (): bool => (auth()->user()?->can('create_receipt') ?? false) && $this->getRecord()->state->isOpenForReceiving())
                ->url(fn (): string => ReceivePurchaseOrder::getUrl(['purchaseOrder' => $this->getRecord()->getKey()], panel: 'warehouse')),
            EditAction::make()->visible(fn (): bool => auth()->user()?->can('update', $this->getRecord()) ?? false),
        ];
    }
}
