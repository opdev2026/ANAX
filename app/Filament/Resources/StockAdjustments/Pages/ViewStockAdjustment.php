<?php

namespace App\Filament\Resources\StockAdjustments\Pages;

use App\Filament\Resources\ApprovalRequests\Concerns\ResolvesApprovalDecisions;
use App\Filament\Resources\StockAdjustments\Actions\StockAdjustmentActions;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewStockAdjustment extends ViewRecord
{
    use ResolvesApprovalDecisions;

    protected static string $resource = StockAdjustmentResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return StockAdjustmentActions::all();
    }
}
