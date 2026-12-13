<?php

namespace App\Filament\Resources\ApprovalDelegations\Pages;

use App\Filament\Resources\ApprovalDelegations\ApprovalDelegationResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;

class CreateApprovalDelegation extends CreateRecord
{
    protected static string $resource = ApprovalDelegationResource::class;

    /**
     * Non-owners can only delegate their own approvals: the delegator is always the signed-in user.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->can('manage_approval_delegations')) {
            $data['delegator_id'] = $user?->getKey();
        }

        $data['created_by'] = $user?->getKey();

        return $data;
    }
}
