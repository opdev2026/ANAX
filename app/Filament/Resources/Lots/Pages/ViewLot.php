<?php

namespace App\Filament\Resources\Lots\Pages;

use App\Filament\Resources\Lots\Actions\LotActions;
use App\Filament\Resources\Lots\LotResource;
use Filament\Resources\Pages\ViewRecord;

class ViewLot extends ViewRecord
{
    protected static string $resource = LotResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LotActions::placeOnHold(),
            LotActions::releaseHold(),
            LotActions::correctExpiry(),
        ];
    }
}
