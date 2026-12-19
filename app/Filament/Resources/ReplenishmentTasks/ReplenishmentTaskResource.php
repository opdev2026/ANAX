<?php

namespace App\Filament\Resources\ReplenishmentTasks;

use App\Enums\ReplenishmentTaskStatus;
use App\Filament\Resources\ReplenishmentTasks\Pages\ListReplenishmentTasks;
use App\Models\ReplenishmentTask;
use App\Services\InventoryControl\InventoryControlException;
use App\Services\InventoryControl\ReplenishmentService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pick-face refill tasks. Tasks are opened by the hourly job; a worker completes one by scanning its bins at the queue page.
 */
class ReplenishmentTaskResource extends Resource
{
    protected static ?string $model = ReplenishmentTask::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|\UnitEnum|null $navigationGroup = 'Inventory control';

    protected static ?string $recordTitleAttribute = 'id';

    protected static ?string $modelLabel = 'replenishment task';

    protected static ?string $pluralModelLabel = 'replenishment tasks';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'lot', 'fromLocation', 'toLocation', 'assignee']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('product.sku')->label('SKU')->searchable(),
                TextColumn::make('lot.lot_number')->label('Lot')->placeholder('—'),
                TextColumn::make('fromLocation.code')->label('From bin'),
                TextColumn::make('toLocation.code')->label('To pick face'),
                TextColumn::make('qty_base')->label('Pieces'),
                TextColumn::make('status')->badge(),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('—'),
                TextColumn::make('completed_at')->label('Completed')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(ReplenishmentTaskStatus::class),
            ])
            ->recordActions([
                Action::make('cancelTask')
                    ->label('Cancel')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (ReplenishmentTask $record): bool => $record->status->isOpen() && (bool) auth()->user()?->can('perform_replenishment'))
                    ->action(function (ReplenishmentTask $record, ReplenishmentService $replenishment): void {
                        try {
                            $replenishment->cancel(auth()->user(), $record);

                            Notification::make()->title('Task cancelled')->success()->send();
                        } catch (InventoryControlException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReplenishmentTasks::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
