<?php

namespace App\Filament\Resources\CloseoutReviews;

use App\Filament\Resources\CloseoutReviews\Pages\ListCloseoutReviews;
use App\Filament\Resources\CloseoutReviews\Pages\ViewCloseoutReview;
use App\Filament\Resources\CloseoutReviews\RelationManagers\LinesRelationManager;
use App\Models\CloseoutReview;
use App\Services\Closeout\CloseoutReviewService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * The weekly closeout review: each line is a lot or slow mover with a decision, and each decision is carried out by
 * CloseoutReviewService. Reviews are generated on the weekday in settings, or now from the list.
 */
class CloseoutReviewResource extends Resource
{
    protected static ?string $model = CloseoutReview::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'Expiry & closeout';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $modelLabel = 'closeout review';

    protected static ?string $pluralModelLabel = 'closeout reviews';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('number')->label('Review #')->searchable()->sortable(),
                TextColumn::make('week_starting')->label('Week of')->date()->sortable(),
                TextColumn::make('warehouse.name')->label('Warehouse')->placeholder('All warehouses'),
                TextColumn::make('state')->badge(),
                TextColumn::make('lines_count')->label('Lines')->counts('lines'),
                TextColumn::make('completed_at')->label('Completed')->dateTime()->placeholder('—'),
            ])
            ->recordActions([
                Action::make('openReview')
                    ->label('Open')
                    ->url(fn (CloseoutReview $record): string => static::getUrl('view', ['record' => $record])),
            ])
            ->recordUrl(fn (CloseoutReview $record): string => static::getUrl('view', ['record' => $record]));
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['warehouse', 'reviewer']);
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->can('view_any_closeout_review') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [
            LinesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCloseoutReviews::route('/'),
            'view' => ViewCloseoutReview::route('/{record}'),
        ];
    }

    /**
     * Generates this week's review now, when none exists yet for the week.
     */
    public static function generateNowAction(): Action
    {
        return Action::make('generateCloseoutReview')
            ->label('Generate this week')
            ->icon(Heroicon::OutlinedSparkles)
            ->color('primary')
            ->requiresConfirmation()
            ->visible(fn (): bool => (bool) Auth::user()?->can('decide_closeout_review'))
            ->action(function (): void {
                $review = app(CloseoutReviewService::class)->generate(now());

                Notification::make()
                    ->title($review === null ? 'This week already has a review' : 'Review '.$review->number.' generated')
                    ->success()
                    ->send();
            });
    }
}
