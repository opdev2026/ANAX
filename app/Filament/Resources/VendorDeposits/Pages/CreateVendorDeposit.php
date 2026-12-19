<?php

namespace App\Filament\Resources\VendorDeposits\Pages;

use App\Filament\Resources\VendorDeposits\VendorDepositResource;
use App\Services\Purchasing\VendorDepositService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateVendorDeposit extends CreateRecord
{
    protected static string $resource = VendorDepositResource::class;

    /**
     * Deposits are recorded through VendorDepositService, which checks the order state and the deposit cap.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(VendorDepositService::class)->record(auth()->user(), $data);
    }
}
