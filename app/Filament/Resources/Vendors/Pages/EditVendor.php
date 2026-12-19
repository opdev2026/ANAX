<?php

namespace App\Filament\Resources\Vendors\Pages;

use App\Filament\Resources\Vendors\VendorResource;
use App\Filament\Resources\Vendors\Widgets\VendorPerformanceWidget;
use App\Models\Vendor;
use App\Services\Vendors\VendorService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditVendor extends EditRecord
{
    protected static string $resource = VendorResource::class;

    /**
     * @return array<class-string>
     */
    protected function getHeaderWidgets(): array
    {
        return [VendorPerformanceWidget::class];
    }

    /**
     * Saved through VendorService, which never changes the code, status or hold reason.
     *
     * @param  Vendor  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(VendorService::class)->update(auth()->user(), $record, Arr::except($data, ['contacts', 'documents']));
    }
}
