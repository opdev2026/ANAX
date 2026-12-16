<?php

namespace App\Filament\Resources\TaxCategories\Pages;

use App\Filament\Resources\TaxCategories\TaxCategoryResource;
use Filament\Resources\Pages\EditRecord;

class EditTaxCategory extends EditRecord
{
    protected static string $resource = TaxCategoryResource::class;
}
