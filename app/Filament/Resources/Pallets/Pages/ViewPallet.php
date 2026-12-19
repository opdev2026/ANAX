<?php

namespace App\Filament\Resources\Pallets\Pages;

use App\Filament\Resources\Pallets\Actions\PalletActions;
use App\Filament\Resources\Pallets\PalletResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPallet extends ViewRecord
{
    protected static string $resource = PalletResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PalletActions::move(),
            PalletActions::dissolve(),
        ];
    }
}
