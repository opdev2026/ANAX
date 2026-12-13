<?php

namespace App\Filament\Resources\ApprovalRequests\Pages;

use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Filament\Resources\ApprovalRequests\Concerns\ResolvesApprovalDecisions;
use Filament\Resources\Pages\ListRecords;

class ListApprovalRequests extends ListRecords
{
    use ResolvesApprovalDecisions;

    protected static string $resource = ApprovalRequestResource::class;
}
