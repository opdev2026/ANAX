<?php

namespace App\Filament\Resources\DistributionAgreements\Pages;

use App\Filament\Resources\DistributionAgreements\DistributionAgreementResource;
use App\Services\Agreements\AgreementService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateDistributionAgreement extends CreateRecord
{
    protected static string $resource = DistributionAgreementResource::class;

    /**
     * Agreements are created through AgreementService (AGR number, status from the dates). Brands, products and
     * the contract file are saved by Filament after the agreement exists.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(AgreementService::class)->create(auth()->user(), $data);
    }
}
