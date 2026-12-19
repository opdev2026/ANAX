<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Models\KitComponent;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\InventoryControl\InventoryControlException;
use App\Services\InventoryControl\KitService;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The bill of components of a kit (assembly only). Saved through KitService, which refuses kits inside kits.
 */
class KitComponentsRelationManager extends RelationManager
{
    protected static string $relationship = 'kitComponents';

    protected static ?string $title = 'Kit components';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['component', 'unit.unitOfMeasure']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('component.sku')->label('Component SKU'),
                TextColumn::make('component.name')->label('Component'),
                TextColumn::make('qty')->label('Quantity per kit'),
                TextColumn::make('unit.unitOfMeasure.name')->label('Unit'),
            ])
            ->headerActions([
                Action::make('setComponents')
                    ->label('Set components')
                    ->visible(fn (): bool => (bool) auth()->user()?->can('manage_kits') && (bool) $this->getOwnerRecord()->is_kit)
                    ->fillForm(fn (): array => ['components' => $this->currentComponents()])
                    ->schema([
                        Repeater::make('components')
                            ->defaultItems(0)
                            ->addActionLabel('Add component')
                            ->schema([
                                Select::make('component_product_id')
                                    ->label('Component')
                                    ->options(fn (): array => Product::query()->where('is_kit', false)->whereKeyNot($this->getOwnerRecord()->getKey())->orderBy('sku')->limit(200)->pluck('sku', 'id')->all())
                                    ->searchable()
                                    ->required(),
                                Select::make('component_unit_id')
                                    ->label('Unit')
                                    ->options(fn (Get $get): array => self::unitOptions($get('component_product_id')))
                                    ->required(),
                                TextInput::make('qty')->label('Quantity per kit')->numeric()->required()->minValue(0.0001),
                            ])
                            ->columns(3),
                    ])
                    ->action(function (array $data, KitService $kits): void {
                        try {
                            $kits->setComponents(auth()->user(), $this->getOwnerRecord(), $data['components'] ?? []);

                            Notification::make()->title('Components saved')->success()->send();
                        } catch (InventoryControlException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->recordActions([]);
    }

    /**
     * @return list<array{component_product_id: int, component_unit_id: int, qty: float}>
     */
    private function currentComponents(): array
    {
        return KitComponent::query()
            ->where('kit_product_id', $this->getOwnerRecord()->getKey())
            ->orderBy('id')
            ->get(['component_product_id', 'component_unit_id', 'qty'])
            ->map(fn (KitComponent $component): array => [
                'component_product_id' => $component->component_product_id,
                'component_unit_id' => $component->component_unit_id,
                'qty' => (float) $component->qty,
            ])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function unitOptions(mixed $componentProductId): array
    {
        if (blank($componentProductId)) {
            return [];
        }

        return ProductUnit::query()
            ->with('unitOfMeasure')
            ->where('product_id', (int) $componentProductId)
            ->get()
            ->mapWithKeys(fn (ProductUnit $unit): array => [$unit->getKey() => $unit->unitOfMeasure?->name.' (× '.$unit->factor.')'])
            ->all();
    }
}
