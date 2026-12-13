<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Users\UserService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable(),
                TextColumn::make('roles.name')->label('Roles')->badge(),
                TextColumn::make('status')->badge(),
                IconColumn::make('mfa_enabled')
                    ->label('MFA')
                    ->boolean()
                    ->state(fn (User $record): bool => $record->hasEnabledAppAuthentication()),
                TextColumn::make('last_login_at')->label('Last login')->dateTime()->sortable()->placeholder('Never'),
            ])
            ->filters([
                SelectFilter::make('roles')->relationship('roles', 'name')->label('Role'),
                SelectFilter::make('status')->options(UserStatus::class),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                self::deactivateAction(),
                self::reactivateAction(),
                self::forcePasswordResetAction(),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function deactivateAction(): Action
    {
        return Action::make('deactivate')
            ->label('Deactivate')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Deactivate user')
            ->modalDescription('All of their sessions end immediately and they cannot sign in. Nothing is deleted; you can reactivate them later.')
            ->schema([
                Select::make('reassign_to_user_id')
                    ->label('Reassign open records to')
                    ->options(fn (?User $record): array => User::query()
                        ->active()
                        ->whereNot('id', $record?->getKey())
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->placeholder('Decide later'),
            ])
            ->visible(fn (User $record): bool => auth()->user()?->can('deactivate_user') && $record->status !== UserStatus::Deactivated && ! $record->is(auth()->user()))
            ->action(function (User $record, array $data, UserService $users): void {
                $users->deactivate($record, auth()->user());

                if (filled($data['reassign_to_user_id'] ?? null)) {
                    $users->reassignRecords($record, User::query()->findOrFail($data['reassign_to_user_id']));
                }

                Notification::make()->title('User deactivated')->success()->send();
            });
    }

    public static function reactivateAction(): Action
    {
        return Action::make('reactivate')
            ->label('Reactivate')
            ->icon(Heroicon::OutlinedArrowPath)
            ->requiresConfirmation()
            ->visible(fn (User $record): bool => auth()->user()?->can('update_user') && $record->status === UserStatus::Deactivated)
            ->action(function (User $record, UserService $users): void {
                $users->reactivate($record, auth()->user());

                Notification::make()->title('User reactivated')->success()->send();
            });
    }

    public static function forcePasswordResetAction(): Action
    {
        return Action::make('forcePasswordReset')
            ->label('Force password reset')
            ->icon(Heroicon::OutlinedKey)
            ->requiresConfirmation()
            ->modalDescription('The user is signed out everywhere and must choose a new password before using any panel.')
            ->visible(fn (User $record): bool => auth()->user()?->can('update_user') && $record->isActive())
            ->action(function (User $record, UserService $users): void {
                $users->forcePasswordReset($record, auth()->user());

                Notification::make()->title('Password reset required at next sign-in')->success()->send();
            });
    }
}
