<?php

namespace App\Filament\Resources\DistributionAgreements\Pages;

use App\Filament\Resources\DistributionAgreements\DistributionAgreementResource;
use App\Models\DistributionAgreement;
use App\Services\Agreements\AgreementService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditDistributionAgreement extends EditRecord
{
    protected static string $resource = DistributionAgreementResource::class;

    /**
     * Saved through AgreementService so a date change also moves the status.
     *
     * @param  DistributionAgreement  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(AgreementService::class)->update(auth()->user(), $record, $data);
    }
}
