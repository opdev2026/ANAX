<?php

namespace App\Filament\Pages;

use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AccessReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Access report';

    protected string $view = 'filament.pages.access-report';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('view_access_report') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->accessQuery())
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('roles.name')->label('Roles')->badge(),
                TextColumn::make('effective_permissions_count')->label('Effective permissions')->sortable(),
                TextColumn::make('last_login_at')->label('Last login')->dateTime()->sortable(),
            ])
            ->defaultSort('id', 'desc');
    }

    /**
     * Effective permissions = direct grants plus grants through any role, counted distinct in SQL.
     */
    private function accessQuery(): Builder
    {
        $userType = (new User)->getMorphClass();

        return User::query()
            ->with('roles')
            ->addSelect([
                'effective_permissions_count' => DB::table('permissions')
                    ->selectRaw('count(distinct permissions.id)')
                    ->where(fn ($query) => $query
                        ->whereIn('permissions.id', DB::table('model_has_permissions')
                            ->select('permission_id')
                            ->where('model_type', $userType)
                            ->whereColumn('model_id', 'users.id'))
                        ->orWhereIn('permissions.id', DB::table('role_has_permissions')
                            ->select('role_has_permissions.permission_id')
                            ->join('model_has_roles', 'model_has_roles.role_id', '=', 'role_has_permissions.role_id')
                            ->where('model_has_roles.model_type', $userType)
                            ->whereColumn('model_has_roles.model_id', 'users.id'))),
            ]);
    }
}
