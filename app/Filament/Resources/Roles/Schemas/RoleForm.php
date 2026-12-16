<?php

namespace App\Filament\Resources\Roles\Schemas;

use App\Filament\Components\ApprovalLimitsRepeater;
use App\Models\Role;
use App\Support\Permissions\PermissionRegistry;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class RoleForm
{
    public const string PERMISSION_FIELD_PREFIX = 'permissions_';

    public static function configure(Schema $schema): Schema
    {
        $permissionSections = collect(app(PermissionRegistry::class)->groups())
            ->map(function (array $permissions, string $group): Section {
                $options = collect($permissions)
                    ->mapWithKeys(fn (string $name): array => [$name => Str::of($name)->replace('_', ' ')->ucfirst()->toString()])
                    ->all();

                return Section::make($group)
                    ->collapsible()
                    ->components([
                        CheckboxList::make(self::permissionFieldName($group))
                            ->label('Permissions')
                            ->options($options)
                            ->bulkToggleable()
                            ->columns(3),
                    ]);
            })
            ->values()
            ->all();

        return $schema
            ->columns(1)
            ->components([
                Section::make('Role')
                    ->columns(2)
                    ->components([
                        TextInput::make('name')
                            ->label('Key')
                            ->required()
                            ->alphaDash()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->disabled(fn (?Role $record): bool => (bool) $record?->is_system),
                        TextInput::make('description')->maxLength(255),
                        Toggle::make('alert_on_new_device')->label('Alert on sign-in from a new device'),
                    ]),
                ...$permissionSections,
                Section::make('Approval limits')
                    ->components([
                        ApprovalLimitsRepeater::make('Limits for members of this role'),
                    ]),
            ]);
    }

    public static function permissionFieldName(string $group): string
    {
        return self::PERMISSION_FIELD_PREFIX.Str::slug($group, '_');
    }

    /**
     * The checkbox state for each permission group, from the role's granted permissions (one query).
     * Edit pages merge this into the form data before fill; checkbox defaults only apply on create.
     *
     * @return array<string, list<string>>
     */
    public static function permissionFieldState(Role $role): array
    {
        $granted = $role->permissions()->pluck('name')->all();

        $state = [];

        foreach (app(PermissionRegistry::class)->groups() as $group => $permissions) {
            $state[self::permissionFieldName($group)] = array_values(array_intersect($permissions, $granted));
        }

        return $state;
    }

    /**
     * Pulls the permission names out of the per-module checkbox fields so they are synced by RoleService.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function extractPermissionNames(array &$data): array
    {
        $names = [];

        foreach (array_keys($data) as $key) {
            if (str_starts_with((string) $key, self::PERMISSION_FIELD_PREFIX)) {
                $names = [...$names, ...array_values($data[$key] ?? [])];
                unset($data[$key]);
            }
        }

        return array_values(array_unique($names));
    }
}
