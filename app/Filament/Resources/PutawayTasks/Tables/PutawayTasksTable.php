<?php

namespace App\Filament\Resources\PutawayTasks\Tables;

use App\Enums\PutawayTaskStatus;
use App\Models\PutawayTask;
use App\Models\User;
use App\Services\Warehouse\PutawayService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PutawayTasksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'suggestedLocation', 'confirmedLocation', 'assignee']))
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('product.sku')->label('SKU')->searchable(),
                TextColumn::make('product.name')->label('Product'),
                TextColumn::make('qty_base')->label('Pieces'),
                TextColumn::make('status')->badge(),
                TextColumn::make('suggestedLocation.code')->label('Suggested bin')->placeholder('—'),
                TextColumn::make('confirmedLocation.code')->label('Put away to')->placeholder('—'),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('—'),
                TextColumn::make('completed_at')->label('Completed')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(PutawayTaskStatus::class),
            ])
            ->recordActions([
                self::assign(),
                self::cancel(),
            ]);
    }

    private static function assign(): Action
    {
        return Action::make('assign')
            ->label('Assign')
            ->icon(Heroicon::OutlinedUserPlus)
            ->visible(fn (PutawayTask $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->schema([
                Select::make('assignee_id')
                    ->label('Assign to')
                    ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->placeholder('Unassigned'),
            ])
            ->fillForm(fn (PutawayTask $record): array => ['assignee_id' => $record->assigned_to])
            ->action(function (PutawayTask $record, array $data, PutawayService $putaway): void {
                $assignee = filled($data['assignee_id'] ?? null) ? User::query()->findOrFail($data['assignee_id']) : null;

                $putaway->assign(auth()->user(), $record, $assignee);

                Notification::make()->title('Task updated')->success()->send();
            });
    }

    private static function cancel(): Action
    {
        return Action::make('cancel')
            ->label('Cancel')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (PutawayTask $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->action(function (PutawayTask $record, PutawayService $putaway): void {
                $putaway->cancel(auth()->user(), $record);

                Notification::make()->title('Task cancelled')->success()->send();
            });
    }
}
