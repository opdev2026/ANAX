<?php

namespace App\Filament\Resources\Disposals\Pages;

use App\Filament\Resources\ApprovalRequests\Concerns\ResolvesApprovalDecisions;
use App\Filament\Resources\Disposals\Actions\DisposalActions;
use App\Filament\Resources\Disposals\DisposalResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewDisposal extends ViewRecord
{
    use ResolvesApprovalDecisions;

    protected static string $resource = DisposalResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return DisposalActions::all();
    }
}
