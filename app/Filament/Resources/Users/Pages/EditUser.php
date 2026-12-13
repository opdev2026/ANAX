<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\Tables\UsersTable;
use App\Filament\Resources\Users\UserResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return UserResource::normalizeFormData($data);
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            UsersTable::deactivateAction(),
            UsersTable::reactivateAction(),
            UsersTable::forcePasswordResetAction(),
        ];
    }
}
