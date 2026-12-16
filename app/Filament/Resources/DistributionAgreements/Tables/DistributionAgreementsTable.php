<?php

namespace App\Filament\Resources\DistributionAgreements\Tables;

use App\Enums\AgreementStatus;
use App\Models\DistributionAgreement;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DistributionAgreementsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['vendor:id,legal_name', 'brands:id,name']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('number')->searchable(),
                TextColumn::make('vendor.legal_name')->label('Vendor')->searchable(),
                TextColumn::make('brands.name')->label('Brands')->listWithLineBreaks()->limitList(3),
                TextColumn::make('territory')->badge()->separator(','),
                TextColumn::make('ends_on')->label('Ends on')->date()->color(fn (DistributionAgreement $record): ?string => $record->ends_on?->lte(now()->addDays((int) $record->alert_days_before_end)) ? 'warning' : null),
                TextColumn::make('status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->options(AgreementStatus::class),
                Filter::make('expiring')
                    ->label('Expiring within 60 days')
                    ->query(fn (Builder $query): Builder => $query->expiringWithin(60)),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
