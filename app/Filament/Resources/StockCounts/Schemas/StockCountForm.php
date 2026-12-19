<?php

namespace App\Filament\Resources\StockCounts\Schemas;

use App\Enums\AbcClass;
use App\Enums\StockCountType;
use App\Models\User;
use App\Models\Warehouse;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StockCountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Count')
                    ->schema([
                        Select::make('warehouse_id')
                            ->label('Warehouse')
                            ->options(fn (): array => Warehouse::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                            ->required()
                            ->searchable(),
                        Select::make('type')
                            ->label('Type')
                            ->options(StockCountType::class)
                            ->required()
                            ->default(StockCountType::Cycle->value),
                        DatePicker::make('scheduled_for')
                            ->label('Scheduled for')
                            ->default(now()->toDateString()),
                        Toggle::make('is_blind')
                            ->label('Blind count (counters do not see expected quantities)')
                            ->default(true),
                        Toggle::make('freeze_movements')
                            ->label('Freeze the counted bins until the count is posted or cancelled')
                            ->default(false),
                    ]),
                Section::make('Scope and counters')
                    ->schema([
                        Select::make('scope_abc')
                            ->label('ABC classes (empty for all)')
                            ->multiple()
                            ->options(AbcClass::class),
                        Select::make('assigned_user_ids')
                            ->label('Counters')
                            ->multiple()
                            ->searchable()
                            ->options(fn (): array => User::query()->active()->orderBy('name')->pluck('name', 'id')->all()),
                        Textarea::make('notes')->rows(2)->maxLength(2000),
                    ]),
            ])
            ->columns(1);
    }
}
