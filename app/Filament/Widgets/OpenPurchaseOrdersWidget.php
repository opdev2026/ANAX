<?php

namespace App\Filament\Widgets;

use App\Enums\PurchaseOrderState;
use App\Enums\ReorderSuggestionStatus;
use App\Models\PurchaseOrder;
use App\Models\ReorderSuggestion;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Dashboard counts for purchasing: orders waiting on a decision, open orders, overdue orders and open reorder lines.
 */
class OpenPurchaseOrdersWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 3;

    public static function canView(): bool
    {
        return auth()->user()?->can('view_any_purchase_order') ?? false;
    }

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        return [
            Stat::make('Awaiting approval', PurchaseOrder::query()->where('state', PurchaseOrderState::AwaitingApproval->value)->count()),
            Stat::make('Open orders', PurchaseOrder::query()->open()->count()),
            Stat::make('Overdue', PurchaseOrder::query()->overdue()->count())->color('danger'),
            Stat::make('Reorder lines', ReorderSuggestion::query()->where('status', ReorderSuggestionStatus::Open->value)->count())
                ->description('Waiting for a purchase order'),
        ];
    }
}
