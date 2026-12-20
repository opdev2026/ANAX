<?php

namespace App\Filament\Resources\CloseoutReviews\RelationManagers;

use App\Enums\CloseoutAction;
use App\Filament\Components\MoneyInput;
use App\Models\CloseoutReviewLine;
use App\Services\Closeout\CloseoutReviewService;
use App\Services\Expiry\ExpiryCloseoutException;
use App\Services\Inventory\InventoryException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * One row per lot or slow mover in the review. Cost columns are hidden without view_cost.
 */
class LinesRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $title = 'Lines';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['lot', 'product']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('lot.lot_number')->label('Lot')->placeholder('—'),
                TextColumn::make('product.name')->label('Product'),
                TextColumn::make('qty_base')->label('Qty')->numeric(),
                TextColumn::make('days_to_expiry')->label('Days to expiry')->placeholder('—'),
                TextColumn::make('days_without_sale')->label('Days without sale')->placeholder('—'),
                TextColumn::make('unit_cost_cents')
                    ->label('Unit cost')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) Auth::user()?->can('view_cost')),
                TextColumn::make('current_price_cents')
                    ->label('Price')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state)),
                TextColumn::make('suggested_action')->label('Suggested')->badge()->placeholder('—'),
                TextColumn::make('chosen_action')->label('Decision')->badge()->placeholder('Not decided'),
                TextColumn::make('new_price_cents')
                    ->label('New price')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->placeholder('—'),
            ])
            ->recordActions([
                $this->chooseAction(),
                $this->applyAction(),
            ]);
    }

    private function chooseAction(): Action
    {
        return Action::make('chooseCloseoutAction')
            ->label('Decide')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (CloseoutReviewLine $record): bool => $record->result_type === null && (bool) Auth::user()?->can('decide_closeout_review'))
            ->schema([
                Select::make('action')
                    ->label('Action')
                    ->options(CloseoutAction::class)
                    ->required(),
                TextInput::make('percent')
                    ->label('Markdown %')
                    ->numeric()
                    ->minValue(0.01)
                    ->maxValue(99.99)
                    ->helperText('For a markdown or a move to closeout: the discount off the list price.'),
                TextInput::make('new_price')
                    ->label('Or a new price')
                    ->numeric()
                    ->minValue(0.01)
                    ->helperText('Overrides the markdown %. Money in the currency units shown.'),
                Textarea::make('note')->label('Note')->rows(2)->maxLength(1000),
            ])
            ->action(function (CloseoutReviewLine $record, array $data, CloseoutReviewService $reviews): void {
                try {
                    $reviews->choose(
                        Auth::user(),
                        $record,
                        CloseoutAction::from((string) $data['action']),
                        isset($data['percent']) ? (float) $data['percent'] : null,
                        isset($data['new_price']) && $data['new_price'] !== null ? MoneyInput::dollarsToCents($data['new_price']) : null,
                        [],
                        $data['note'] ?? null,
                    );

                    Notification::make()->title('Decision recorded')->success()->send();
                } catch (ExpiryCloseoutException|InventoryException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    private function applyAction(): Action
    {
        return Action::make('applyCloseoutAction')
            ->label('Apply')
            ->icon(Heroicon::OutlinedBolt)
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (CloseoutReviewLine $record): bool => $record->chosen_action !== null && $record->result_type === null
                && (bool) Auth::user()?->can('decide_closeout_review'))
            ->action(function (CloseoutReviewLine $record, CloseoutReviewService $reviews): void {
                try {
                    $reviews->apply(Auth::user(), $record);

                    Notification::make()->title('Decision applied')->success()->send();
                } catch (ExpiryCloseoutException|InventoryException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }
}
