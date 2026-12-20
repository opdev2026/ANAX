<?php

namespace App\Filament\Resources\Recalls\Pages;

use App\Filament\Resources\Recalls\RecallResource;
use App\Models\Vendor;
use App\Services\Recall\RecallService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRecall extends CreateRecord
{
    protected static string $resource = RecallResource::class;

    protected static ?string $title = 'New recall';

    /**
     * The recall, its lots and its customer list are created by RecallService in one transaction.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $vendor = isset($data['vendor_id']) ? Vendor::query()->find($data['vendor_id']) : null;

        return app(RecallService::class)->open(
            auth()->user(),
            (string) $data['reason'],
            array_map('intval', $data['lot_ids'] ?? []),
            $vendor,
        );
    }
}
