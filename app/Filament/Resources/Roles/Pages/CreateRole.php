<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Services\Roles\RoleService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $permissionNames = RoleForm::extractPermissionNames($data);

        $role = parent::handleRecordCreation(array_merge($data, ['is_system' => false]));

        return app(RoleService::class)->syncPermissions($role, $permissionNames, auth()->user());
    }
}
