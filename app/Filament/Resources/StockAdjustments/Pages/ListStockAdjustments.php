<?php

namespace App\Filament\Resources\StockAdjustments\Pages;

use App\Filament\Resources\ApprovalRequests\Concerns\ResolvesApprovalDecisions;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStockAdjustments extends ListRecords
{
    use ResolvesApprovalDecisions;

    protected static string $resource = StockAdjustmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
