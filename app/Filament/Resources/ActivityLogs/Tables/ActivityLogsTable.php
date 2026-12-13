<?php

namespace App\Filament\Resources\ActivityLogs\Tables;

use App\Models\ApprovalDelegation;
use App\Models\ApprovalRule;
use App\Models\DocumentSequence;
use App\Models\ReasonCode;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ActivityLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('causer.name')->label('By')->placeholder('System'),
                TextColumn::make('subject_type')->label('Subject')->formatStateUsing(fn (?string $state): string => class_basename((string) $state)),
                TextColumn::make('subject_id')->label('Subject ID'),
                TextColumn::make('event')->badge()->placeholder('—'),
                TextColumn::make('description')->limit(80),
            ])
            ->filters([
                SelectFilter::make('event')
                    ->options(fn (): array => [
                        'created' => 'Created',
                        'updated' => 'Updated',
                        'deleted' => 'Deleted',
                        'deactivated' => 'Deactivated',
                        'reactivated' => 'Reactivated',
                        'password_reset_forced' => 'Password reset forced',
                        'permissions_synced' => 'Permissions synced',
                    ]),
                SelectFilter::make('subject_type')
                    ->label('Subject type')
                    ->options(fn (): array => [
                        User::class => 'User',
                        Role::class => 'Role',
                        ApprovalRule::class => 'Approval rule',
                        ApprovalDelegation::class => 'Approval delegation',
                        ReasonCode::class => 'Reason code',
                        DocumentSequence::class => 'Document sequence',
                    ]),
                Filter::make('causer')
                    ->schema([
                        Select::make('causer_id')
                            ->label('Caused by')
                            ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable(),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['causer_id'] ?? null, fn (Builder $q, $id) => $q->where('causer_type', User::class)->where('causer_id', $id))),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
