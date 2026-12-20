<?php

namespace App\Filament\Resources\Recalls\Schemas;

use App\Models\Lot;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RecallForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Recall')
                ->schema([
                    Textarea::make('reason')->label('Reason')->required()->rows(2)->maxLength(2000),
                    Select::make('vendor_id')
                        ->label('Vendor (for a return to the supplier)')
                        ->relationship('vendor', 'legal_name')
                        ->searchable()
                        ->preload()
                        ->placeholder('None'),
                    Select::make('lot_ids')
                        ->label('Lots')
                        ->multiple()
                        ->required()
                        ->searchable()
                        ->options(fn (): array => Lot::query()
                            ->with('product')
                            ->orderByDesc('id')
                            ->limit(500)
                            ->get()
                            ->mapWithKeys(fn (Lot $lot): array => [$lot->getKey() => $lot->lot_number.' · '.($lot->product?->sku ?? '')])
                            ->all())
                        ->helperText('Every customer who received these lots is listed when the recall opens.'),
                ])
                ->columns(1),
        ])->columns(1);
    }
}
