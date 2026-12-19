<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Filament\Resources\PurchaseOrders\Actions\PurchaseOrderActions;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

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
            EditAction::make()->visible(fn (): bool => auth()->user()?->can('update', $this->getRecord()) ?? false),
        ];
    }
}
