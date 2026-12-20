<?php

namespace App\Filament\Resources\Recalls\Pages;

use App\Filament\Resources\Recalls\Actions\RecallActions;
use App\Filament\Resources\Recalls\RecallResource;
use Filament\Resources\Pages\ViewRecord;

class ViewRecall extends ViewRecord
{
    protected static string $resource = RecallResource::class;

    protected function getHeaderActions(): array
    {
        return [
            RecallActions::holdLots(),
            RecallActions::notifyCustomers(),
            RecallActions::refreshCustomers(),
            RecallActions::returnToVendor(),
            RecallActions::close(),
        ];
    }
}
