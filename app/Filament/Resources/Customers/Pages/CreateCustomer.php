<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Services\Customers\CustomerService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    /**
     * Accounts are created through CustomerService (number, status by type, default terms and price list).
     * The repeaters are saved by Filament after the account exists.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(CustomerService::class)->create(
            auth()->user(),
            Arr::except($data, ['addresses', 'contacts', 'certificates']),
        );
    }
}
