<?php

namespace App\Filament\Resources\ApprovalRequests\Pages;

use App\Filament\Resources\ApprovalRequests\Actions\ApprovalDecisionActions;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Filament\Resources\ApprovalRequests\Concerns\ResolvesApprovalDecisions;
use Filament\Resources\Pages\ViewRecord;

class ViewApprovalRequest extends ViewRecord
{
    use ResolvesApprovalDecisions;

    protected static string $resource = ApprovalRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ApprovalDecisionActions::approve(),
            ApprovalDecisionActions::reject(),
        ];
    }
}
