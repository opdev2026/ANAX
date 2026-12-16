<?php

namespace App\Filament\Resources\CreditRequests;

use App\Enums\CreditRequestStatus;
use App\Filament\Components\MoneyInput;
use App\Filament\Resources\CreditRequests\Pages\ListCreditRequests;
use App\Models\CreditRequest;
use App\Models\PaymentTerm;
use App\Services\Customers\CreditRequestService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Credit requests are created from a customer and decided by the owner. This resource is the owner's queue.
 */
class CreditRequestResource extends Resource
{
    protected static ?string $model = CreditRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?string $slug = 'credit-requests';

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'customer:id,display_name,account_number',
                'requester:id,name',
                'requestedPaymentTerm:id,name',
            ]))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('customer.display_name')->label('Customer')->searchable(),
                TextColumn::make('customer.account_number')->label('Account'),
                TextColumn::make('requester.name')->label('Requested by'),
                TextColumn::make('requested_limit_cents')->label('Limit')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state)),
                TextColumn::make('requestedPaymentTerm.name')->label('Terms'),
                TextColumn::make('status')->badge(),
                TextColumn::make('created_at')->label('Requested')->dateTime(),
            ])
            ->filters([
                SelectFilter::make('status')->options(CreditRequestStatus::class),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Approve')
                    ->color('success')
                    ->visible(fn (CreditRequest $record): bool => (bool) auth()->user()?->can('approve_credit_terms_grant')
                        && $record->status === CreditRequestStatus::Pending)
                    ->schema([
                        MoneyInput::make('approved_limit_cents')->label('Approved limit')
                            ->helperText('Leave empty to approve the requested limit.'),
                        Select::make('approved_payment_term_id')->label('Approved terms')
                            ->options(fn (): array => PaymentTerm::query()->where('is_active', true)->pluck('name', 'id')->all())
                            ->helperText('Leave empty to approve the requested terms.'),
                    ])
                    ->action(function (CreditRequest $record, array $data, CreditRequestService $credit): void {
                        $credit->approve(
                            auth()->user(),
                            $record,
                            filled($data['approved_limit_cents'] ?? null) ? (int) $data['approved_limit_cents'] : null,
                            filled($data['approved_payment_term_id'] ?? null) ? PaymentTerm::query()->findOrFail($data['approved_payment_term_id']) : null,
                        );

                        Notification::make()->title('Credit granted')->success()->send();
                    }),
                Action::make('reject')
                    ->label('Reject')
                    ->color('danger')
                    ->visible(fn (CreditRequest $record): bool => (bool) auth()->user()?->can('approve_credit_terms_grant')
                        && $record->status === CreditRequestStatus::Pending)
                    ->schema([
                        Textarea::make('reason')->required()->maxLength(1000),
                    ])
                    ->action(function (CreditRequest $record, array $data, CreditRequestService $credit): void {
                        $credit->reject(auth()->user(), $record, (string) $data['reason']);

                        Notification::make()->title('Credit request rejected')->success()->send();
                    }),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCreditRequests::route('/'),
        ];
    }
}
