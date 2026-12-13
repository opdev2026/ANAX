<?php

namespace App\Filament\Resources\Roles\Actions;

use App\Filament\Resources\Roles\RoleResource;
use App\Models\Role;
use App\Services\Roles\RoleService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

class DuplicateRoleAction
{
    public static function make(): Action
    {
        return Action::make('duplicate')
            ->label('Duplicate')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->schema([
                TextInput::make('name')
                    ->label('New role key')
                    ->required()
                    ->alphaDash()
                    ->maxLength(255)
                    ->unique('roles', 'name'),
            ])
            ->visible(fn (Role $record): bool => auth()->user()?->can('create_role') ?? false)
            ->action(function (Role $record, array $data, RoleService $roles) {
                $copy = $roles->duplicateRole($record, $data['name']);

                Notification::make()->title('Role duplicated')->success()->send();

                return redirect(RoleResource::getUrl('edit', ['record' => $copy]));
            });
    }
}
