<?php

namespace App\Filament\Resources\PurchaseOrders\Schemas;

use App\Enums\AllocationBasis;
use App\Enums\ChargeType;
use App\Enums\PurchaseOrderType;
use App\Filament\Components\MoneyInput;
use App\Models\PaymentTerm;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Vendor;
use App\Models\Warehouse;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Header, lines and charges of a purchase order. Lines and charges are plain repeaters that the service saves, so
 * the form never writes them through a relationship. Closeout-only line fields show when the type is not Regular.
 */
class PurchaseOrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Order')->columns(2)->components([
                    Select::make('vendor_id')
                        ->label('Vendor')
                        ->required()
                        ->searchable()
                        ->options(fn (): array => Vendor::query()->active()->orderBy('legal_name')->limit(100)->pluck('legal_name', 'id')->all())
                        ->getSearchResultsUsing(fn (string $search): array => Vendor::query()->active()->where('legal_name', 'like', "%{$search}%")->orderBy('legal_name')->limit(50)->pluck('legal_name', 'id')->all())
                        ->getOptionLabelUsing(fn (mixed $value): ?string => Vendor::query()->whereKey($value)->value('legal_name'))
                        ->helperText(fn (Get $get): ?string => self::vendorHint($get('vendor_id'))),
                    Select::make('warehouse_id')
                        ->label('Receiving warehouse')
                        ->required()
                        ->options(fn (): array => Warehouse::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                    Select::make('type')
                        ->label('Type')
                        ->options(PurchaseOrderType::class)
                        ->default(PurchaseOrderType::Regular->value)
                        ->required(),
                    DatePicker::make('order_date')->default(now()->toDateString())->required(),
                    DatePicker::make('expected_date')->helperText('Defaults to the order date plus the vendor lead time.'),
                    Select::make('payment_term_id')
                        ->label('Payment terms')
                        ->options(fn (): array => PaymentTerm::query()->where('is_active', true)->pluck('name', 'id')->all()),
                    TextInput::make('vendor_reference')->label('Vendor reference')->maxLength(255),
                    TextInput::make('ship_via')->maxLength(255),
                    Textarea::make('notes')->rows(2)->maxLength(2000)->columnSpanFull(),
                    Textarea::make('internal_notes')->label('Internal notes')->rows(2)->maxLength(2000)->columnSpanFull(),
                ]),
                Section::make('Lines')->components([
                    Repeater::make('lines')
                        ->defaultItems(1)
                        ->minItems(1)
                        ->addActionLabel('Add line')
                        ->schema(self::lineSchema()),
                ]),
                Section::make('Expected landed cost')
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost'))
                    ->components([
                        Repeater::make('charges')
                            ->defaultItems(0)
                            ->addActionLabel('Add charge')
                            ->columns(5)
                            ->schema([
                                Select::make('type')->options(ChargeType::class)->required(),
                                TextInput::make('description')->maxLength(255),
                                Select::make('vendor_id')
                                    ->label('Forwarder or broker')
                                    ->options(fn (): array => Vendor::query()->active()->pluck('legal_name', 'id')->all()),
                                MoneyInput::make('estimated_cents')->label('Estimated')->required(),
                                Select::make('allocation_basis')->label('Allocate')->options(AllocationBasis::class)->required(),
                            ]),
                    ]),
            ]);
    }

    /**
     * The fields of one purchase order line. Also used by the Revise action.
     *
     * @return list<Component>
     */
    public static function lineSchema(): array
    {
        $isCloseout = fn (Get $get): bool => $get('../../type') !== PurchaseOrderType::Regular->value;

        return [
            Hidden::make('id'),
            Select::make('product_id')
                ->label('Product')
                ->required()
                ->searchable()
                ->live()
                ->columnSpan(2)
                ->getSearchResultsUsing(fn (string $search): array => Product::query()->active()->search($search)->orderBy('sku')->limit(50)->get()
                    ->mapWithKeys(fn (Product $product): array => [$product->getKey() => "{$product->sku} — {$product->name}"])
                    ->all())
                ->getOptionLabelUsing(fn (mixed $value): ?string => self::productLabel($value)),
            Select::make('product_unit_id')
                ->label('Unit')
                ->required()
                ->options(fn (Get $get): array => self::buyableUnitOptions($get('product_id'))),
            TextInput::make('uom_qty')->label('Qty (unit)')->numeric()->minValue(0.0001)->required(),
            MoneyInput::make('unit_cost_cents')
                ->label('Unit cost')
                ->helperText('Blank uses the vendor price list.'),
            TextInput::make('vendor_part_number')->label('Vendor part #')->maxLength(255),
            DatePicker::make('expected_expires_on')
                ->label('Expires')
                ->visibleJs("\$get('../../type') !== 'regular'")
                ->dehydrated(fn (Get $get): bool => $isCloseout($get)),
            TextInput::make('condition')
                ->maxLength(255)
                ->visibleJs("\$get('../../type') !== 'regular'")
                ->dehydrated(fn (Get $get): bool => $isCloseout($get)),
            MoneyInput::make('planned_price_cents')
                ->label('Planned price per piece')
                ->visibleJs("\$get('../../type') !== 'regular'")
                ->dehydrated(fn (Get $get): bool => $isCloseout($get)),
            TextInput::make('notes')->maxLength(255)->columnSpanFull(),
        ];
    }

    /**
     * Buyable units of one product, labelled "Carton (24 pcs)".
     *
     * @return array<int, string>
     */
    public static function buyableUnitOptions(mixed $productId): array
    {
        if (blank($productId)) {
            return [];
        }

        return ProductUnit::query()
            ->with('unitOfMeasure')
            ->where('product_id', $productId)
            ->where('can_buy', true)
            ->get()
            ->mapWithKeys(fn (ProductUnit $unit): array => [$unit->getKey() => $unit->label])
            ->all();
    }

    private static function productLabel(mixed $productId): ?string
    {
        $product = Product::query()->find($productId, ['id', 'sku', 'name']);

        return $product === null ? null : "{$product->sku} — {$product->name}";
    }

    private static function vendorHint(mixed $vendorId): ?string
    {
        if (blank($vendorId)) {
            return null;
        }

        $vendor = Vendor::query()->whereKey($vendorId)->first(['id', 'lead_time_days', 'minimum_order_cents']);

        if ($vendor === null) {
            return null;
        }

        $minimum = $vendor->minimum_order_cents !== null && auth()->user()?->can('view_vendor_private')
            ? ' Minimum order $'.number_format($vendor->minimum_order_cents / 100, 2).'.'
            : '';

        return "Lead time {$vendor->lead_time_days} day(s).{$minimum}";
    }
}
