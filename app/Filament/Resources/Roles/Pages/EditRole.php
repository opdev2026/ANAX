<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\Actions\DuplicateRoleAction;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Models\Role;
use App\Services\Roles\RoleService;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Role $role */
        $role = $this->getRecord();

        return [...$data, ...RoleForm::permissionFieldState($role)];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $permissionNames = RoleForm::extractPermissionNames($data);

        $updated = parent::handleRecordUpdate($record, $data);

        return app(RoleService::class)->syncPermissions($updated, $permissionNames, auth()->user());
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DuplicateRoleAction::make(),
        ];
    }
}
