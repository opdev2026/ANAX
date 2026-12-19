<?php

namespace App\Filament\Resources\Locations\Pages;

use App\Filament\Resources\Locations\Actions\LocationActions;
use App\Filament\Resources\Locations\LocationResource;
use App\Models\Location;
use App\Services\Inventory\LocationService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditLocation extends EditRecord
{
    protected static string $resource = LocationResource::class;

    /**
     * @param  Location  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(LocationService::class)->update(auth()->user(), $record, $data);
    }

    protected function getHeaderActions(): array
    {
        return [
            LocationActions::freeze(),
            LocationActions::unfreeze(),
        ];
    }
}
