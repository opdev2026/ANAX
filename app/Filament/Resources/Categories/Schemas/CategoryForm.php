<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Filament\Components\CategoryOptions;
use App\Filament\Components\SlugField;
use App\Models\Category;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        $creating = $schema->getOperation() === 'create';

        return $schema
            ->columns(1)
            ->components([
                Section::make('Category')->columns(2)->components([
                    Select::make('parent_id')
                        ->label('Parent category')
                        ->options(fn (?Category $record): array => CategoryOptions::for($record))
                        ->searchable()
                        ->placeholder('Top level'),
                    SlugField::autoFillFrom(TextInput::make('name')->required()->maxLength(255), $creating),
                    SlugField::slug(),
                    SlugField::companion(),
                    Textarea::make('description')->rows(3)->columnSpanFull(),
                    TextInput::make('sort_order')->numeric()->default(0)->minValue(0),
                    Toggle::make('is_web_visible')->label('Visible on storefront')->default(true),
                ]),
                Section::make('Expiry thresholds')
                    ->description('Overrides the global thresholds for products in this category (used by expiry handling, Phase 08).')
                    ->columns(2)
                    ->components([
                        TextInput::make('expiry_short_dated_days')->label('Short-dated (days to expiry)')->numeric()->minValue(0),
                        TextInput::make('expiry_closeout_days')->label('Closeout (days to expiry)')->numeric()->minValue(0),
                        TagsInput::make('expiry_alert_days')
                            ->label('Alert days')
                            ->placeholder('Add a number and press Enter')
                            ->columnSpanFull()
                            ->dehydrateStateUsing(fn (?array $state): ?array => collect($state ?? [])
                                ->map(fn ($day): int => (int) $day)
                                ->filter(fn (int $day): bool => $day > 0)
                                ->values()
                                ->all() ?: null),
                    ]),
            ]);
    }
}
