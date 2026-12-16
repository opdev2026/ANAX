<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\ApprovalRequests\Concerns\ResolvesApprovalDecisions;
use App\Filament\Resources\Customers\CustomerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCustomers extends ListRecords
{
    use ResolvesApprovalDecisions;

    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
