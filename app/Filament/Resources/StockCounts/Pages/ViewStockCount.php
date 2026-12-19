<?php

namespace App\Filament\Resources\StockCounts\Pages;

use App\Filament\Resources\StockCounts\Actions\StockCountActions;
use App\Filament\Resources\StockCounts\StockCountResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewStockCount extends ViewRecord
{
    protected static string $resource = StockCountResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return StockCountActions::all();
    }
}
