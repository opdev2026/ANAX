<?php

namespace App\Filament\Resources\Warehouses\RelationManagers;

use App\Enums\LocationType;
use App\Filament\Resources\Locations\LocationResource;
use App\Models\Location;
use App\Services\Inventory\WarehouseLayoutService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Locations of one warehouse. Bins are generated from a range of aisles, racks, levels and bins; a re-run skips
 * codes that already exist.
 */
class LocationsRelationManager extends RelationManager
{
    protected static string $relationship = 'locations';

    protected static ?string $title = 'Locations';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('zone'))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('barcode'),
                TextColumn::make('zone.code')->label('Zone')->placeholder('—'),
                TextColumn::make('type')->badge(),
                IconColumn::make('is_pick_face')->label('Pick face')->boolean(),
                IconColumn::make('is_frozen')->label('Frozen')->boolean(),
                IconColumn::make('is_system')->label('System')->boolean(),
            ])
            ->headerActions([
                Action::make('generateLocations')
                    ->label('Generate bins')
                    ->icon(Heroicon::OutlinedSquares2x2)
                    ->visible(fn (): bool => (bool) auth()->user()?->can('generate_locations'))
                    ->schema([
                        Section::make('Aisles')->columns(2)->components([
                            TextInput::make('aisle_from')->required()->maxLength(4)->default('A'),
                            TextInput::make('aisle_to')->required()->maxLength(4)->default('A'),
                        ]),
                        Section::make('Racks, levels and bins')->columns(2)->components([
                            TextInput::make('rack_from')->required()->numeric()->minValue(1)->default(1),
                            TextInput::make('rack_to')->required()->numeric()->minValue(1)->default(1),
                            TextInput::make('level_from')->required()->numeric()->minValue(1)->default(1),
                            TextInput::make('level_to')->required()->numeric()->minValue(1)->default(1),
                            TextInput::make('bin_from')->required()->numeric()->minValue(1)->default(1),
                            TextInput::make('bin_to')->required()->numeric()->minValue(1)->default(1),
                        ]),
                        Section::make('Settings')->columns(2)->components([
                            Select::make('type')->options(LocationType::class)->required()->default(LocationType::Storage->value),
                            Toggle::make('is_pick_face')->label('Pick face'),
                        ]),
                    ])
                    ->action(function (array $data, WarehouseLayoutService $layout): void {
                        $result = $layout->generateLocations(auth()->user(), $this->getOwnerRecord(), $data);

                        Notification::make()
                            ->title("Created {$result['created']} locations, skipped {$result['skipped']} existing")
                            ->success()
                            ->send();
                    }),
            ])
            ->recordUrl(fn (Location $record): string => LocationResource::getUrl('edit', ['record' => $record]))
            ->defaultSort('id', 'desc');
    }
}
