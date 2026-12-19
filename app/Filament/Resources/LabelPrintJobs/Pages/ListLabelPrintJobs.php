<?php

namespace App\Filament\Resources\LabelPrintJobs\Pages;

use App\Filament\Resources\LabelPrintJobs\LabelPrintJobResource;
use Filament\Resources\Pages\ListRecords;

class ListLabelPrintJobs extends ListRecords
{
    protected static string $resource = LabelPrintJobResource::class;
}
