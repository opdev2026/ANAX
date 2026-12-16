<?php

namespace App\Filament\Resources\Vendors\Pages;

use App\Filament\Resources\Vendors\VendorResource;
use App\Services\Vendors\VendorService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateVendor extends CreateRecord
{
    protected static string $resource = VendorResource::class;

    /**
     * Vendors are created through VendorService (VEN code, Active status). Contacts and documents are saved by
     * Filament after the vendor exists.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(VendorService::class)->create(auth()->user(), Arr::except($data, ['contacts', 'documents']));
    }
}
