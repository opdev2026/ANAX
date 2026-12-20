<?php

namespace App\Filament\Resources\NrvWritedowns\Pages;

use App\Filament\Resources\ApprovalRequests\Concerns\ResolvesApprovalDecisions;
use App\Filament\Resources\NrvWritedowns\NrvWritedownResource;
use Filament\Resources\Pages\ListRecords;

class ListNrvWritedowns extends ListRecords
{
    use ResolvesApprovalDecisions;

    protected static string $resource = NrvWritedownResource::class;
}
