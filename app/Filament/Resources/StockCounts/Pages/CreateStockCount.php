<?php

namespace App\Filament\Resources\StockCounts\Pages;

use App\Filament\Resources\StockCounts\StockCountResource;
use App\Services\InventoryControl\StockCountService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateStockCount extends CreateRecord
{
    protected static string $resource = StockCountResource::class;

    protected static ?string $title = 'Schedule stock count';

    /**
     * Counts are scheduled through StockCountService (number, scope, assignments). Nothing is snapshotted until it starts.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(StockCountService::class)->schedule(auth()->user(), [
            'warehouse_id' => $data['warehouse_id'],
            'type' => $data['type'],
            'scheduled_for' => $data['scheduled_for'] ?? null,
            'is_blind' => $data['is_blind'] ?? true,
            'freeze_movements' => $data['freeze_movements'] ?? false,
            'notes' => $data['notes'] ?? null,
            'scope' => [
                'abc' => $data['scope_abc'] ?? [],
            ],
            'assigned_user_ids' => $data['assigned_user_ids'] ?? [],
        ]);
    }
}
