<?php

namespace App\Filament\Resources\VendorDeposits\Pages;

use App\Filament\Resources\VendorDeposits\VendorDepositResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVendorDeposits extends ListRecords
{
    protected static string $resource = VendorDepositResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
