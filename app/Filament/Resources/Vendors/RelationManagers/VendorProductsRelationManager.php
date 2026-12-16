<?php

namespace App\Filament\Resources\Vendors\RelationManagers;

use App\Filament\Components\MoneyInput;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Vendor;
use App\Services\Vendors\VendorCostService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Vendor cost history. Costs are visible only with view_any_vendor_product, and a new cost is set through
 * VendorCostService, which closes the previous row.
 */
class VendorProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'vendorProducts';

    protected static ?string $title = 'Costs';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('view_any_vendor_product');
    }

    public function isReadOnly(): bool
    {
        return ! auth()->user()?->can('set_vendor_cost');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product:id,name', 'unit.unitOfMeasure:id,name']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('product.name')->label('Product')->searchable(),
                TextColumn::make('vendor_part_number')->label('Vendor part #'),
                TextColumn::make('cost_cents')->label('Cost')->formatStateUsing(fn (?int $state): string => MoneyInput::format($state)),
                TextColumn::make('effective_from')->date(),
                TextColumn::make('effective_to')->date()->placeholder('Current'),
                IconColumn::make('is_preferred')->label('Preferred')->boolean(),
            ])
            ->headerActions([
                Action::make('setCost')
                    ->label('Set new cost')
                    ->visible(fn (): bool => (bool) auth()->user()?->can('set_vendor_cost'))
                    ->schema([
                        Select::make('product_id')->label('Product')->required()
                            ->options(fn (): array => Product::query()->orderBy('name')->limit(200)->pluck('name', 'id')->all())
                            ->searchable()
                            ->live(),
                        Select::make('product_unit_id')->label('Unit')->required()
                            ->options(fn (Get $get): array => ProductUnit::query()
                                ->where('product_id', $get('product_id'))
                                ->get()
                                ->mapWithKeys(fn (ProductUnit $unit): array => [$unit->getKey() => $unit->label])
                                ->all()),
                        MoneyInput::make('cost_cents')->label('Cost per unit')->required(),
                        DatePicker::make('effective_from')->required()->default(now()),
                        Toggle::make('is_preferred')->label('Preferred vendor for this product'),
                    ])
                    ->action(function (array $data, VendorCostService $costs): void {
                        /** @var Vendor $vendor */
                        $vendor = $this->getOwnerRecord();

                        $costs->setCost(
                            auth()->user(),
                            $vendor,
                            Product::query()->findOrFail($data['product_id']),
                            ProductUnit::query()->findOrFail($data['product_unit_id']),
                            (int) $data['cost_cents'],
                            CarbonImmutable::parse($data['effective_from']),
                            ['is_preferred' => (bool) ($data['is_preferred'] ?? false)],
                        );
                    }),
            ])
            ->defaultSort('id', 'desc');
    }
}
