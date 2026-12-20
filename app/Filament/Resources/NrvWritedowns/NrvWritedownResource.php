<?php

namespace App\Filament\Resources\NrvWritedowns;

use App\Enums\ApprovalRuleKey;
use App\Enums\WriteDownState;
use App\Filament\Components\MoneyInput;
use App\Filament\Resources\NrvWritedowns\Pages\ListNrvWritedowns;
use App\Models\NrvWritedown;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\ApprovalVisibility;
use App\Services\Closeout\NrvWritedownService;
use App\Services\Expiry\ExpiryCloseoutException;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * NRV write-downs: proposed each night from markdowns below cost, approved through the approvals engine. Cost columns are
 * hidden without view_cost. Approval posts the lot's carrying cost; the journal entry comes in Phase 13.
 */
class NrvWritedownResource extends Resource
{
    protected static ?string $model = NrvWritedown::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingDown;

    protected static string|\UnitEnum|null $navigationGroup = 'Accounting';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $modelLabel = 'NRV write-down';

    protected static ?string $pluralModelLabel = 'NRV write-downs';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'lot',
                'approver',
                'approvalRequests' => fn ($requests) => $requests->pending(),
            ]))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('number')->label('Write-down #')->searchable()->sortable(),
                TextColumn::make('lot.lot_number')->label('Lot')->searchable(),
                TextColumn::make('qty_base')->label('Qty')->numeric(),
                TextColumn::make('unit_cost_cents')
                    ->label('Unit cost')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) Auth::user()?->can('view_cost')),
                TextColumn::make('nrv_per_unit_cents')
                    ->label('NRV per unit')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) Auth::user()?->can('view_cost')),
                TextColumn::make('writedown_cents')
                    ->label('Write-down')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) Auth::user()?->can('view_cost')),
                TextColumn::make('state')->badge(),
                TextColumn::make('approver.name')->label('Approved by')->placeholder('—'),
                TextColumn::make('proposed_at')->label('Proposed')->dateTime(),
            ])
            ->filters([
                SelectFilter::make('state')->options(WriteDownState::class),
            ])
            ->recordActions([
                self::approveAction(),
                self::rejectAction(),
            ]);
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->can('view_any_nrv_writedown') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNrvWritedowns::route('/'),
        ];
    }

    private static function approveAction(): Action
    {
        return Action::make('approveNrvWritedown')
            ->label('Approve')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (NrvWritedown $record, mixed $livewire): bool => $record->state === WriteDownState::Proposed
                && ApprovalVisibility::canDecide($record->approvalRequests->first(), $livewire, ApprovalRuleKey::NrvWritedown->permissionName()))
            ->action(function (NrvWritedown $record, NrvWritedownService $writedowns): void {
                try {
                    $writedowns->approve(Auth::user(), $record);

                    Notification::make()->title('Write-down approved and posted to the lot cost')->success()->send();
                } catch (ExpiryCloseoutException|ApprovalException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }

    private static function rejectAction(): Action
    {
        return Action::make('rejectNrvWritedown')
            ->label('Reject')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (NrvWritedown $record, mixed $livewire): bool => $record->state === WriteDownState::Proposed
                && ApprovalVisibility::canDecide($record->approvalRequests->first(), $livewire, ApprovalRuleKey::NrvWritedown->permissionName()))
            ->schema([
                Textarea::make('reason')->label('Reason')->required()->rows(2),
            ])
            ->action(function (NrvWritedown $record, array $data, NrvWritedownService $writedowns): void {
                try {
                    $writedowns->reject(Auth::user(), $record, (string) $data['reason']);

                    Notification::make()->title('Write-down rejected')->success()->send();
                } catch (ExpiryCloseoutException|ApprovalException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                }
            });
    }
}
