<?php

namespace App\Filament\Resources\StockAdjustments\Pages;

use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Services\InventoryControl\AdjustmentService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateStockAdjustment extends CreateRecord
{
    protected static string $resource = StockAdjustmentResource::class;

    protected static ?string $title = 'New stock adjustment';

    /**
     * The draft and its lines are created by AdjustmentService in one transaction. Nothing moves until it is approved.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(AdjustmentService::class)->createWithLines(
            auth()->user(),
            Arr::only($data, ['warehouse_id', 'reason_code_id', 'notes']),
            $data['lines'] ?? [],
        );
    }
}
