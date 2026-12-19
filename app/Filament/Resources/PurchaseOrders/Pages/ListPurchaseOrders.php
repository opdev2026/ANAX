<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Enums\PurchaseOrderState;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPurchaseOrders extends ListRecords
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => auth()->user()?->can('create_purchase_order') ?? false),
        ];
    }

    /**
     * @return array<string|int, Tab>
     */
    public function getTabs(): array
    {
        return [
            'draft' => Tab::make('Draft')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('state', PurchaseOrderState::Draft->value)),
            'awaiting_approval' => Tab::make('Awaiting approval')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('state', PurchaseOrderState::AwaitingApproval->value)),
            'open' => Tab::make('Open')->modifyQueryUsing(fn (Builder $query): Builder => $query->open()),
            'received' => Tab::make('Received')->modifyQueryUsing(fn (Builder $query): Builder => $query->where('state', PurchaseOrderState::Received->value)),
            'closed' => Tab::make('Closed')->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('state', [PurchaseOrderState::Closed->value, PurchaseOrderState::Cancelled->value])),
            'all' => Tab::make('All'),
        ];
    }
}
