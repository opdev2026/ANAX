<?php

namespace App\Filament\Resources\Products\Actions;

use App\Enums\PriceAdjustmentMode;
use App\Enums\ProductStatus;
use App\Filament\Components\CategoryOptions;
use App\Filament\Components\PriceAdjustmentFields;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Services\Catalog\ProductActivationException;
use App\Services\Catalog\ProductService;
use App\Services\Pricing\PriceService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/**
 * Product lifecycle and bulk actions, shared by the table, the edit page and the variants relation manager.
 * Each action calls a service; the actions only check permissions and show the outcome.
 */
class ProductActions
{
    public static function activate(): Action
    {
        return Action::make('activate')
            ->label('Activate')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (Product $record): bool => (bool) auth()->user()?->can('activate_product')
                && $record->status !== ProductStatus::Active
                && $record->status->canBeActivated())
            ->action(function (Product $record, ProductService $products): void {
                try {
                    $products->activate($record);

                    Notification::make()->title('Product activated')->success()->send();
                } catch (ProductActivationException $exception) {
                    Notification::make()
                        ->title('Not ready to activate')
                        ->body('Still missing: '.implode(', ', $exception->missing).'.')
                        ->danger()
                        ->persistent()
                        ->send();
                }
            });
    }

    public static function deactivate(): Action
    {
        return Action::make('deactivate')
            ->label('Deactivate')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('warning')
            ->requiresConfirmation()
            ->visible(fn (Product $record): bool => (bool) auth()->user()?->can('activate_product')
                && $record->status === ProductStatus::Active)
            ->action(function (Product $record, ProductService $products): void {
                $products->deactivate($record);

                Notification::make()->title('Product deactivated')->success()->send();
            });
    }

    public static function discontinue(): Action
    {
        return Action::make('discontinue')
            ->label('Discontinue')
            ->icon(Heroicon::OutlinedArchiveBoxXMark)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('A discontinued product cannot be sold or bought again. This cannot be undone from here.')
            ->visible(fn (Product $record): bool => (bool) auth()->user()?->can('update_product')
                && $record->status->canBeDiscontinued())
            ->action(function (Product $record, ProductService $products): void {
                $products->discontinue($record);

                Notification::make()->title('Product discontinued')->success()->send();
            });
    }

    /**
     * Uses the attributes saved on the product (Variant attributes section).
     */
    public static function generateVariants(): Action
    {
        return Action::make('generateVariants')
            ->label('Generate variants')
            ->icon(Heroicon::OutlinedSquares2x2)
            ->requiresConfirmation()
            ->modalDescription('Creates a variant for every combination of the saved attribute values that does not exist yet.')
            ->visible(fn (): bool => (bool) auth()->user()?->can('update_product'))
            ->action(function (ProductService $products, Page|RelationManager $livewire): void {
                $product = $livewire instanceof RelationManager ? $livewire->getOwnerRecord() : $livewire->getRecord();

                $attributes = $product->variantAttributes
                    ->map(fn ($attribute): array => ['name' => $attribute->name, 'values' => $attribute->values ?? []])
                    ->all();

                $created = $products->generateVariants($product, $attributes);

                Notification::make()->title("{$created} variant(s) created")->success()->send();
            });
    }

    /**
     * Bulk price change over the products of a category and/or brand, in one price list.
     */
    public static function bulkPriceUpdate(): Action
    {
        return Action::make('bulkPriceUpdate')
            ->label('Bulk price update')
            ->icon(Heroicon::OutlinedCurrencyDollar)
            ->color('gray')
            ->visible(fn (): bool => (bool) auth()->user()?->can('bulk_update_price'))
            ->schema([
                Select::make('price_list_id')
                    ->label('Price list')
                    ->options(fn (): array => PriceList::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                    ->required(),
                Select::make('category_id')
                    ->label('Category (optional)')
                    ->options(fn (): array => CategoryOptions::for())
                    ->searchable(),
                Select::make('brand_id')
                    ->label('Brand (optional)')
                    ->relationship('brand', 'name')
                    ->searchable(),
                ...PriceAdjustmentFields::make(),
            ])
            ->action(function (array $data, PriceService $prices): void {
                $productIds = Product::query()
                    ->when(filled($data['category_id'] ?? null), fn ($query) => $query->where('category_id', $data['category_id']))
                    ->when(filled($data['brand_id'] ?? null), fn ($query) => $query->where('brand_id', $data['brand_id']))
                    ->pluck('id');

                $items = PriceListItem::query()
                    ->where('price_list_id', $data['price_list_id'])
                    ->whereIn('product_id', $productIds)
                    ->approved()
                    ->whereNull('effective_to')
                    ->get();

                $changed = $prices->adjustItems(
                    $items,
                    PriceAdjustmentMode::from($data['mode']),
                    (float) $data['amount'],
                    Carbon::parse($data['effective_from']),
                    auth()->user(),
                );

                Notification::make()->title("{$changed} price(s) changed")->success()->send();
            });
    }
}
