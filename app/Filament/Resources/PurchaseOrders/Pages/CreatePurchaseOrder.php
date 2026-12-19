<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Services\Purchasing\PurchaseOrderService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreatePurchaseOrder extends CreateRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    /**
     * Saved through PurchaseOrderService, which numbers the order, prices the lines and saves lines and charges together.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(PurchaseOrderService::class)->create(
            auth()->user(),
            Arr::except($data, ['lines', 'charges']),
            array_values($data['lines'] ?? []),
            array_values($data['charges'] ?? []),
        );
    }
}
