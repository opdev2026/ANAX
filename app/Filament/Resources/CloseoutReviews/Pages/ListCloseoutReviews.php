<?php

namespace App\Filament\Resources\CloseoutReviews\Pages;

use App\Filament\Resources\CloseoutReviews\CloseoutReviewResource;
use Filament\Resources\Pages\ListRecords;

class ListCloseoutReviews extends ListRecords
{
    protected static string $resource = CloseoutReviewResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CloseoutReviewResource::generateNowAction(),
        ];
    }
}
