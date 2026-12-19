<?php

namespace App\Filament\Resources\Transfers\Pages;

use App\Filament\Resources\Transfers\TransferResource;
use App\Services\InventoryControl\TransferService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateTransfer extends CreateRecord
{
    protected static string $resource = TransferResource::class;

    protected static ?string $title = 'New transfer';

    /**
     * The transfer and its lines are created by TransferService in one transaction. Stock moves when it is shipped.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(TransferService::class)->createWithLines(
            auth()->user(),
            Arr::only($data, ['type', 'from_warehouse_id', 'to_warehouse_id', 'notes']),
            $data['lines'] ?? [],
        );
    }
}
