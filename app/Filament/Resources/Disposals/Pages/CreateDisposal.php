<?php

namespace App\Filament\Resources\Disposals\Pages;

use App\Filament\Resources\Disposals\DisposalResource;
use App\Services\InventoryControl\DisposalService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateDisposal extends CreateRecord
{
    protected static string $resource = DisposalResource::class;

    protected static ?string $title = 'New disposal';

    /**
     * The draft and its lines are created by DisposalService in one transaction. Submit it with its photo when needed.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(DisposalService::class)->createWithLines(
            auth()->user(),
            Arr::only($data, ['type', 'warehouse_id', 'reason_code_id', 'recipient_name', 'recipient_details', 'notes']),
            $data['lines'] ?? [],
        );
    }
}
