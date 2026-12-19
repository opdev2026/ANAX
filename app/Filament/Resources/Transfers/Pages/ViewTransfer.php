<?php

namespace App\Filament\Resources\Transfers\Pages;

use App\Filament\Resources\Transfers\Actions\TransferActions;
use App\Filament\Resources\Transfers\TransferResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewTransfer extends ViewRecord
{
    protected static string $resource = TransferResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return TransferActions::all();
    }
}
